<?php

namespace App\Domain\Orders;

use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;

/**
 * Completa solo el pedido entregado y pagado (ADR-018). Lo llaman el cambio a
 * «Entregado» y la aprobación del pago, en cualquier orden. Al completarse, la comisión
 * del vendedor pasa sola a «Por pagar».
 */
class OrderAutoCompletion
{
    public function __construct(private ChangeOrderStatus $changeStatus) {}

    public function attempt(Order $order, ?User $triggeredBy): bool
    {
        $order->refresh();

        if ($triggeredBy === null
            || $order->status !== OrderStatus::InProgress
            || $order->logistics_status !== LogisticsStatus::Delivered
            || $order->payment_status !== PaymentStatus::Paid) {
            return false;
        }

        $this->changeStatus->applyAutomatically($order, OrderStatus::Completed, $triggeredBy, 'Automático: entregado y pagado');

        return true;
    }
}
