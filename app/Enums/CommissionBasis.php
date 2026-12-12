<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Sobre qué se calcula la comisión de los vendedores (ADR-017, D-33).
 */
enum CommissionBasis: string implements HasDescription, HasLabel
{
    case Sale = 'sale';
    case Profit = 'profit';

    public function getLabel(): string
    {
        return match ($this) {
            self::Sale => 'Sobre la venta',
            self::Profit => 'Sobre la ganancia',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Sale => 'Valor de los productos menos descuentos, sin envío.',
            self::Profit => 'Lo que le queda a la tienda: venta menos IVA, costo del proveedor, gastos, descuentos y mensajería que asume la tienda.',
        };
    }

    /** Texto corto para el vendedor (nunca muestra costos). */
    public function sellerText(): string
    {
        return match ($this) {
            self::Sale => 'sobre los productos',
            self::Profit => 'sobre la ganancia de cada venta',
        };
    }
}
