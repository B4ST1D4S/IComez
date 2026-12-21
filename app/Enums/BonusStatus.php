<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Estado de un bono de descuento de cliente (D-55). Un bono disponible se usa en un pedido
 * o se anula; si el pedido se cancela, el bono vuelve a quedar disponible. El vencimiento no
 * es un estado: un bono disponible con fecha pasada simplemente ya no se puede usar.
 */
enum BonusStatus: string implements HasColor, HasLabel
{
    case Available = 'available';
    case Used = 'used';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Available => 'Disponible',
            self::Used => 'Usado',
            self::Cancelled => 'Anulado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Used => 'info',
            self::Cancelled => 'gray',
        };
    }

    /** @return list<self> */
    public function transitions(): array
    {
        return match ($this) {
            self::Available => [self::Used, self::Cancelled],
            self::Used => [self::Available],
            self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return $target !== $this && in_array($target, $this->transitions(), true);
    }
}
