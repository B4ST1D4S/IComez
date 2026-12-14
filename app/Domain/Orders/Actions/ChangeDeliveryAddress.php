<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderRuleException;
use App\Models\Order;

/**
 * El cliente corrige la dirección de entrega de su pedido desde la tienda (ADR-013) mientras
 * siga en confirmación: dirección, barrio y referencia. La zona no cambia aquí, porque de ella
 * depende el valor del envío ya calculado; para otra zona debe escribir por WhatsApp o hacer un
 * pedido aparte. Queda en el historial con la dirección anterior.
 */
class ChangeDeliveryAddress
{
    public function byCustomer(Order $order, string $address, ?string $neighborhood, ?string $addressDetails): Order
    {
        if (! $order->acceptsCustomerAdditions()) {
            throw new OrderRuleException("El pedido {$order->code} ya fue confirmado. Escríbenos por WhatsApp para cambiar la dirección.");
        }

        $address = trim($address);
        $neighborhood = trim((string) $neighborhood) ?: null;
        $addressDetails = trim((string) $addressDetails) ?: null;

        if (mb_strlen($address) < 5) {
            throw new OrderRuleException('La dirección parece incompleta.');
        }

        if ($address === $order->address && $neighborhood === $order->neighborhood && $addressDetails === $order->address_details) {
            return $order;
        }

        $previous = $order->address.($order->neighborhood ? ', '.$order->neighborhood : '');
        // Otra dirección o barrio: el punto compartido ya no sirve y confundiría al mensajero.
        $movedAway = $address !== $order->address || $neighborhood !== $order->neighborhood;
        $order->forceFill([
            'address' => mb_substr($address, 0, 200),
            'neighborhood' => $neighborhood !== null ? mb_substr($neighborhood, 0, 100) : null,
            'address_details' => $addressDetails !== null ? mb_substr($addressDetails, 0, 150) : null,
            ...($movedAway ? ['delivery_lat' => null, 'delivery_lng' => null, 'delivery_location_accuracy' => null] : []),
        ])->save();

        OrderHistory::record($order, 'commercial', $order->status->value, $order->status->value, null,
            'Dirección cambiada por el cliente desde la tienda (antes: '.$previous.')');

        return $order;
    }
}
