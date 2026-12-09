<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Tipos de movimiento del stock físico propio (sección 11, ADR-004). */
enum InventoryMovementType: string implements HasLabel
{
    case Entry = 'entry';
    case Exit = 'exit';
    case Adjustment = 'adjustment';
    case Return = 'return';

    public function getLabel(): string
    {
        return match ($this) {
            self::Entry => 'Entrada',
            self::Exit => 'Salida',
            self::Adjustment => 'Ajuste',
            self::Return => 'Devolución',
        };
    }
}
