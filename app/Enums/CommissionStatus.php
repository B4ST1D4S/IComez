<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Estado de la comisión de un vendedor por un pedido (ADR-017). Avanza sola con el
 * pedido: se crea «Pedido en curso», pasa a «Por pagar» cuando el pedido se completa y
 * a «Anulada» si se cancela. «Pagada» la marca una persona con permiso.
 */
enum CommissionStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Earned = 'earned';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pedido en curso',
            self::Earned => 'Por pagar',
            self::Paid => 'Pagada',
            self::Cancelled => 'Anulada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'gray',
            self::Earned => 'warning',
            self::Paid => 'success',
            self::Cancelled => 'danger',
        };
    }

    /** @return list<self> */
    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Earned, self::Cancelled],
            self::Earned => [self::Paid, self::Cancelled],
            self::Paid, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->transitions(), true);
    }
}
