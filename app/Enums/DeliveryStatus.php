<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Estado de la entrega local con mensajero (ADR-014). Va de la mano del estado
 * logístico del pedido: al salir pasa a «En reparto», al entregar a «Entregado».
 */
enum DeliveryStatus: string implements HasColor, HasLabel
{
    case Assigned = 'assigned';
    case OnRoute = 'on_route';
    case Issue = 'issue';
    case Delivered = 'delivered';

    public function getLabel(): string
    {
        return match ($this) {
            self::Assigned => 'Asignada',
            self::OnRoute => 'En ruta',
            self::Issue => 'Con novedad',
            self::Delivered => 'Entregada',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Assigned => 'gray',
            self::OnRoute => 'info',
            self::Issue => 'danger',
            self::Delivered => 'success',
        };
    }

    /** @return list<self> */
    public function transitions(): array
    {
        return match ($this) {
            self::Assigned => [self::OnRoute],
            self::OnRoute => [self::Delivered, self::Issue],
            self::Issue => [self::OnRoute, self::Delivered],
            self::Delivered => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return $target !== $this && in_array($target, $this->transitions(), true);
    }

    /** Sigue pendiente de entregar (el mensajero la ve en su lista). */
    public function isActive(): bool
    {
        return $this !== self::Delivered;
    }
}
