<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\OrderAutoCompletion;
use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderRuleException;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cambia el estado logístico del pedido (sección 15.1). Solo se mueve un pedido
 * confirmado: no se despacha nada cuya disponibilidad no se confirmó (ADR-007).
 * Al empezar a preparar un pedido confirmado, su estado comercial pasa a «En proceso».
 * Las incidencias requieren una nota.
 * Trazabilidad (ADR-018): despachar exige guía registrada o mensajero asignado, y una
 * devolución exige guía de devolución o una nota. Entregado y pagado → se completa solo.
 */
class ChangeLogisticsStatus
{
    public function __construct(private OrderAutoCompletion $autoCompletion) {}

    public function handle(Order $order, LogisticsStatus $target, User $user, ?string $note = null): Order
    {
        if (! $user->can('orders.logistics')) {
            throw new OrderRuleException('No tienes permiso para cambiar el estado logístico.');
        }

        return $this->apply($order, $target, $user, $note);
    }

    /**
     * Aplica la transición sin revisar el permiso general. Solo para acciones que ya
     * autorizaron al usuario de otra forma (el mensajero asignado, ADR-014) o para la guía
     * del proveedor que despacha él mismo (D-36, sin usuario: queda como «Sistema»).
     */
    public function apply(Order $order, LogisticsStatus $target, ?User $user, ?string $note = null): Order
    {
        if ($target === LogisticsStatus::Incident && blank($note)) {
            throw new OrderRuleException('Describe la incidencia.');
        }

        return DB::transaction(function () use ($order, $target, $user, $note): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $current = $locked->logistics_status;

            if (! in_array($locked->status, [OrderStatus::Confirmed, OrderStatus::InProgress, OrderStatus::Completed], true)) {
                throw new OrderRuleException('Primero confirma el pedido (disponibilidad con el proveedor).');
            }

            if ($locked->status === OrderStatus::Completed && $target !== LogisticsStatus::Returned) {
                throw new OrderRuleException('El pedido está completado; solo se puede registrar una devolución.');
            }

            if (! $current->canTransitionTo($target)) {
                throw new OrderRuleException("No se puede pasar de «{$current->getLabel()}» a «{$target->getLabel()}».");
            }

            $supplierDispatched = $locked->supplierDispatches()->whereIn('status', ['dispatched', 'delivered', 'incident'])->exists();

            if ($target === LogisticsStatus::Dispatched && ! $locked->shipments()->where('kind', 'outbound')->exists() && ! $locked->delivery()->exists() && ! $supplierDispatched) {
                throw new OrderRuleException('Registra la guía de la transportadora (con su foto), asigna un mensajero o espera a que el proveedor despache su guía.');
            }

            if ($target === LogisticsStatus::Returned && blank($note) && ! $locked->shipments()->where('kind', 'return')->exists()) {
                throw new OrderRuleException('Registra la guía de devolución o escribe cómo se recibió la devolución.');
            }

            $locked->logistics_status = $target;

            if ($locked->status === OrderStatus::Confirmed && $target === LogisticsStatus::Preparing) {
                $locked->status = OrderStatus::InProgress;
                OrderHistory::record($locked, 'commercial', OrderStatus::Confirmed->value, OrderStatus::InProgress->value, $user, 'Automático al iniciar la preparación');
            }

            $locked->save();

            OrderHistory::record($locked, 'logistics', $current->value, $target->value, $user, $note);

            if ($target === LogisticsStatus::Delivered) {
                $this->autoCompletion->attempt($locked, $user);
            }

            $order->setRawAttributes($locked->refresh()->getAttributes(), true);

            return $order;
        });
    }
}
