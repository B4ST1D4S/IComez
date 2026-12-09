<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Disponibilidad de una oferta de proveedor (sección 11).
 * "Reportada disponible" NO es reserva ni garantía de existencia.
 * El estado "Reservada" pertenece a las reservas de pedidos, no a la oferta.
 */
enum AvailabilityStatus: string implements HasColor, HasLabel
{
    case ReportedAvailable = 'reported_available';
    case PendingConfirmation = 'pending_confirmation';
    case Confirmed = 'confirmed';
    case OutOfStock = 'out_of_stock';
    case Outdated = 'outdated';

    public function getLabel(): string
    {
        return match ($this) {
            self::ReportedAvailable => 'Reportada disponible',
            self::PendingConfirmation => 'Pendiente de confirmar',
            self::Confirmed => 'Confirmada',
            self::OutOfStock => 'Agotada',
            self::Outdated => 'Desactualizada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Confirmed => 'success',
            self::ReportedAvailable => 'info',
            self::PendingConfirmation => 'warning',
            self::OutOfStock => 'danger',
            self::Outdated => 'gray',
        };
    }

    /** Permite vender bajo pedido (sujeto a confirmación con el proveedor). */
    public function allowsSelling(): bool
    {
        return in_array($this, [self::ReportedAvailable, self::Confirmed, self::PendingConfirmation], true);
    }
}
