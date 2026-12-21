<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Bonuses\CustomerBonuses;
use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderInventory;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Sellers\SellerCommissions;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Único punto para cambiar el estado comercial del pedido (sección 15.1).
 * - Cancelar exige motivo, que el paquete no haya salido y que no haya pagos aprobados;
 *   libera las reservas de stock propio.
 * - Completar exige entrega y pago completos; descuenta el stock propio reservado.
 */
class ChangeOrderStatus
{
    public function __construct(private OrderInventory $inventory, private SellerCommissions $commissions) {}

    public function handle(Order $order, OrderStatus $target, User $user, ?string $note = null): Order
    {
        $permission = $target === OrderStatus::Cancelled ? 'orders.cancel' : 'orders.manage';

        if (! $user->can($permission)) {
            throw new OrderRuleException("No tienes permiso para pasar el pedido a «{$target->getLabel()}».");
        }

        return $this->apply($order, $target, $user, $note);
    }

    /**
     * Cambio automático (ADR-018): solo confirmar (el proveedor respondió que hay existencia)
     * o completar (entregado y pagado). Lo dispara el sistema o la persona que hizo el paso
     * anterior; las mismas reglas de negocio se validan igual.
     */
    public function applyAutomatically(Order $order, OrderStatus $target, ?User $triggeredBy, string $note): Order
    {
        if (! in_array($target, [OrderStatus::Confirmed, OrderStatus::Completed], true)) {
            throw new \LogicException('Solo se confirma o completa automáticamente.');
        }

        if ($target === OrderStatus::Completed && $triggeredBy === null) {
            throw new \LogicException('Completar requiere a quien hizo el último paso (descuenta inventario a su nombre).');
        }

        return $this->apply($order, $target, $triggeredBy, $note);
    }

    private function apply(Order $order, OrderStatus $target, ?User $user, ?string $note): Order
    {
        return DB::transaction(function () use ($order, $target, $user, $note): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $current = $locked->status;

            if (! $current->canTransitionTo($target)) {
                throw new OrderRuleException("No se puede pasar de «{$current->getLabel()}» a «{$target->getLabel()}».");
            }

            $this->guard($locked, $target, $note);

            $locked->status = $target;

            match ($target) {
                OrderStatus::Confirmed => $locked->confirmed_at = now(),
                OrderStatus::Completed => $locked->completed_at = now(),
                OrderStatus::Cancelled => $locked->forceFill(['cancelled_at' => now(), 'cancellation_reason' => $note]),
                default => null,
            };

            $locked->save();

            if ($target === OrderStatus::Cancelled) {
                $this->inventory->release($locked);
                // El bono usado vuelve a quedar disponible para el cliente (D-55).
                app(CustomerBonuses::class)->release($locked);
            }

            if ($target === OrderStatus::Completed && $user !== null) {
                $this->inventory->consume($locked, $user);
            }

            $this->commissions->syncWithOrder($locked);

            OrderHistory::record($locked, 'commercial', $current->value, $target->value, $user, $note);

            $order->setRawAttributes($locked->getAttributes(), true);

            return $order;
        });
    }

    private function guard(Order $order, OrderStatus $target, ?string $note): void
    {
        if ($target === OrderStatus::Cancelled) {
            if (blank($note)) {
                throw new OrderRuleException('Indica el motivo de la cancelación.');
            }

            if ($order->logistics_status->hasLeftWarehouse()) {
                throw new OrderRuleException('El pedido ya fue despachado: gestiona la devolución antes de cancelarlo.');
            }

            if ($order->approvedPaymentsTotal() > 0) {
                throw new OrderRuleException('El pedido tiene pagos aprobados: registra el reembolso antes de cancelarlo.');
            }
        }

        if ($target === OrderStatus::Completed) {
            $problems = [];

            if ($order->logistics_status !== LogisticsStatus::Delivered) {
                $problems[] = 'El pedido aún no figura como entregado.';
            }

            if ($order->payment_status !== PaymentStatus::Paid) {
                $problems[] = 'El pedido no está pagado por completo.';
            }

            if ($problems !== []) {
                throw new OrderRuleException('No se puede completar:', $problems);
            }
        }
    }
}
