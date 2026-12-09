<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * A qué cantidad corresponde el costo reportado por el proveedor.
 * Regla 8.4: no asumir que un precio es unitario.
 */
enum CostBasis: string implements HasLabel
{
    case Unit = 'unit';
    case Pack = 'pack';
    case Box = 'box';

    public function getLabel(): string
    {
        return match ($this) {
            self::Unit => 'Por unidad',
            self::Pack => 'Por paquete',
            self::Box => 'Por caja',
        };
    }
}
