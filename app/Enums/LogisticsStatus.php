<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Estado logístico del pedido (sección 15.1). Los despachos múltiples y las guías
 * (sección 17) llegan en la Fase 1C; por ahora el estado vive en el pedido.
 */
enum LogisticsStatus: string implements HasColor, HasLabel
{
    case PendingDispatch = 'pending_dispatch';
    case Preparing = 'preparing';
    case Dispatched = 'dispatched';
    case InTransit = 'in_transit';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Incident = 'incident';
    case Returned = 'returned';

    public function getLabel(): string
    {
        return match ($this) {
            self::PendingDispatch => 'Pendiente de despacho',
            self::Preparing => 'Preparando',
            self::Dispatched => 'Despachado',
            self::InTransit => 'En tránsito',
            self::OutForDelivery => 'En reparto',
            self::Delivered => 'Entregado',
            self::Incident => 'Incidencia',
            self::Returned => 'Devuelto',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::PendingDispatch => 'gray',
            self::Preparing => 'warning',
            self::Dispatched, self::InTransit, self::OutForDelivery => 'info',
            self::Delivered => 'success',
            self::Incident, self::Returned => 'danger',
        };
    }

    /** @return list<self> */
    public function transitions(): array
    {
        return match ($this) {
            self::PendingDispatch => [self::Preparing],
            self::Preparing => [self::Dispatched, self::PendingDispatch],
            self::Dispatched => [self::InTransit, self::OutForDelivery, self::Delivered, self::Incident],
            self::InTransit => [self::OutForDelivery, self::Delivered, self::Incident],
            self::OutForDelivery => [self::Delivered, self::Incident],
            self::Incident => [self::OutForDelivery, self::Dispatched, self::Returned, self::Delivered],
            self::Delivered => [self::Returned],
            self::Returned => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return $target !== $this && in_array($target, $this->transitions(), true);
    }

    /** El paquete ya salió (no se puede cancelar el pedido sin gestionar la devolución). */
    public function hasLeftWarehouse(): bool
    {
        return ! in_array($this, [self::PendingDispatch, self::Preparing], true);
    }
}
