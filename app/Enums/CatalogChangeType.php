<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Novedad detectada al sincronizar el catálogo de un proveedor (ADR-016), o registrada por
 * el propio proveedor en IComez (costo, precio sugerido, disponibilidad o cantidad).
 */
enum CatalogChangeType: string implements HasColor, HasIcon, HasLabel
{
    case Created = 'created';
    case Discovered = 'discovered';
    case CostUp = 'cost_up';
    case CostDown = 'cost_down';
    case OutOfStock = 'out_of_stock';
    case BackInStock = 'back_in_stock';
    case SupplierUpdate = 'supplier_update';

    public function getLabel(): string
    {
        return match ($this) {
            self::Created => 'Creado en IComez',
            self::Discovered => 'Nuevo en el proveedor',
            self::CostUp => 'Subió el costo',
            self::CostDown => 'Bajó el costo',
            self::OutOfStock => 'Agotado',
            self::BackInStock => 'Volvió a estar disponible',
            self::SupplierUpdate => 'Actualizado por el proveedor',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Created => 'primary',
            self::Discovered => 'info',
            self::CostUp, self::OutOfStock => 'danger',
            self::CostDown, self::BackInStock => 'success',
            self::SupplierUpdate => 'warning',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Created => Heroicon::OutlinedSparkles,
            self::Discovered => Heroicon::OutlinedEye,
            self::CostUp => Heroicon::OutlinedArrowTrendingUp,
            self::CostDown => Heroicon::OutlinedArrowTrendingDown,
            self::OutOfStock => Heroicon::OutlinedNoSymbol,
            self::BackInStock => Heroicon::OutlinedCheckCircle,
            self::SupplierUpdate => Heroicon::OutlinedPencilSquare,
        };
    }

    /** Cambia el costo (afecta el precio sugerido y el margen). */
    public function isCostChange(): bool
    {
        return in_array($this, [self::CostUp, self::CostDown], true);
    }
}
