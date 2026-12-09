<?php

namespace App\Domain\Deliveries;

use App\Domain\Orders\Actions\ChangeLogisticsStatus;
use App\Enums\LogisticsStatus;
use App\Models\Order;
use App\Models\User;

/**
 * Lleva el estado logístico del pedido al que corresponde según la entrega, pasando
 * por los estados intermedios (cada paso queda en el historial del pedido).
 */
final class DeliveryLogistics
{
    /** Camino corto hacia «En reparto» desde cada estado. */
    private const PATH_TO_OUT_FOR_DELIVERY = [
        'pending_dispatch' => [LogisticsStatus::Preparing, LogisticsStatus::Dispatched, LogisticsStatus::OutForDelivery],
        'preparing' => [LogisticsStatus::Dispatched, LogisticsStatus::OutForDelivery],
        'dispatched' => [LogisticsStatus::OutForDelivery],
        'in_transit' => [LogisticsStatus::OutForDelivery],
        'incident' => [LogisticsStatus::OutForDelivery],
    ];

    public function __construct(private ChangeLogisticsStatus $changeLogistics) {}

    public function outForDelivery(Order $order, User $courier, string $note): Order
    {
        foreach (self::PATH_TO_OUT_FOR_DELIVERY[$order->logistics_status->value] ?? [] as $step) {
            $order = $this->changeLogistics->apply($order, $step, $courier, $step === LogisticsStatus::OutForDelivery ? $note : 'Automático al salir el mensajero');
        }

        return $order;
    }

    public function to(Order $order, LogisticsStatus $target, User $courier, ?string $note = null): Order
    {
        return $order->logistics_status === $target ? $order : $this->changeLogistics->apply($order, $target, $courier, $note);
    }
}
