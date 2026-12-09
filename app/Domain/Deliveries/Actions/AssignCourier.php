<?php

namespace App\Domain\Deliveries\Actions;

use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderRuleException;
use App\Enums\DeliveryStatus;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Asigna (o cambia) el mensajero de una entrega local (ADR-014). Solo pedidos
 * confirmados y aún sin entregar; el mensajero debe ser un usuario activo con rol
 * «Mensajero» de la misma organización (empleado o independiente).
 */
class AssignCourier
{
    public function handle(Order $order, User $courier, User $by): Delivery
    {
        if (! $by->can('orders.logistics')) {
            throw new OrderRuleException('No tienes permiso para asignar mensajeros.');
        }

        if (! $courier->is_active || $courier->portal() !== 'courier' || $courier->organization_id !== $order->organization_id) {
            throw new OrderRuleException('Elige un mensajero activo.');
        }

        return DB::transaction(function () use ($order, $courier, $by): Delivery {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [OrderStatus::Confirmed, OrderStatus::InProgress], true)) {
                throw new OrderRuleException('Solo se asignan mensajeros a pedidos confirmados y sin cerrar.');
            }

            if (in_array($locked->logistics_status, [LogisticsStatus::Delivered, LogisticsStatus::Returned], true)) {
                throw new OrderRuleException('El pedido ya fue entregado o devuelto.');
            }

            $delivery = Delivery::query()->where('order_id', $locked->id)->lockForUpdate()->first();

            if ($delivery?->status === DeliveryStatus::OnRoute && $delivery->courier_id !== $courier->id) {
                throw new OrderRuleException('El mensajero ya va en camino. Pídele que reporte una novedad antes de cambiarlo.');
            }

            $previous = $delivery?->courier;
            $delivery ??= new Delivery;
            $delivery->order_id = $locked->id;
            $delivery->organization_id = $locked->organization_id;
            $delivery->courier_id = $courier->id;
            $delivery->assigned_by = $by->id;

            if ($delivery->status === DeliveryStatus::Issue && $previous?->id !== $courier->id) {
                $delivery->status = DeliveryStatus::Assigned;
            }

            $delivery->save();

            OrderHistory::record($locked, 'logistics', $locked->logistics_status->value, $locked->logistics_status->value, $by,
                $previous !== null && $previous->id !== $courier->id
                    ? "Mensajero cambiado: {$previous->name} → {$courier->name}"
                    : "Mensajero asignado: {$courier->name}");

            return $delivery;
        });
    }
}
