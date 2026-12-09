<?php

namespace App\Domain\Orders;

use App\Models\Order;
use App\Models\OrderStatusChange;
use App\Models\User;

/**
 * Registra cada cambio de estado del pedido en su historial (sección 15.1).
 */
final class OrderHistory
{
    public static function record(Order $order, string $dimension, ?string $from, string $to, ?User $user = null, ?string $note = null): void
    {
        $change = new OrderStatusChange;
        $change->forceFill([
            'organization_id' => $order->organization_id,
            'order_id' => $order->id,
            'dimension' => $dimension,
            'from_status' => $from,
            'to_status' => $to,
            'user_id' => $user?->id,
            'note' => $note,
            'created_at' => now(),
        ])->save();
    }
}
