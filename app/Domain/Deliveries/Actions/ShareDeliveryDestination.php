<?php

namespace App\Domain\Deliveries\Actions;

use App\Domain\Deliveries\Coordinates;
use App\Domain\Orders\OrderRuleException;
use App\Models\Delivery;
use App\Models\Order;

/**
 * El cliente comparte, si quiere, su ubicación para la entrega (ADR-014): el mensajero
 * llega directo y el progreso se calcula por distancia. Se puede cambiar hasta entregar.
 */
class ShareDeliveryDestination
{
    public function handle(Order $order, Coordinates $point): Delivery
    {
        $delivery = Delivery::query()->where('order_id', $order->id)->first();

        if ($delivery === null || ! $delivery->status->isActive()) {
            throw new OrderRuleException('Tu pedido aún no tiene mensajero asignado.');
        }

        if (! $point->isPrecise()) {
            throw new OrderRuleException('La ubicación no es precisa. Intenta de nuevo con el GPS activo.');
        }

        $delivery->destination_lat = $point->lat();
        $delivery->destination_lng = $point->lng();
        $delivery->destination_shared_at = now();
        $delivery->save();

        return $delivery;
    }
}
