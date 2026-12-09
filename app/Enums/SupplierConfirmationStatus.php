<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Respuesta del proveedor sobre la existencia de un pedido (ADR-018). Nunca se confía en
 * el catálogo: cada pedido con productos del proveedor se le consulta.
 */
enum SupplierConfirmationStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Partial = 'partial';
    case Unavailable = 'unavailable';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Esperando al proveedor',
            self::Confirmed => 'Hay existencia',
            self::Partial => 'Existencia parcial',
            self::Unavailable => 'Sin existencia',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Confirmed => 'success',
            self::Partial => 'warning',
            self::Unavailable => 'danger',
        };
    }

    /** @return list<self> */
    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Partial, self::Unavailable],
            // Se puede corregir una respuesta mientras el pedido no avance (lo valida el dominio).
            self::Partial, self::Unavailable => [self::Confirmed, self::Partial, self::Unavailable],
            self::Confirmed => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->transitions(), true);
    }
}
