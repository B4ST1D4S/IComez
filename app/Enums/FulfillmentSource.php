<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * De dónde sale cada línea del pedido (ADR-004): stock propio reservado o despacho
 * desde el proveedor (sujeto a confirmación).
 */
enum FulfillmentSource: string implements HasLabel
{
    case OwnStock = 'own_stock';
    case Supplier = 'supplier';

    public function getLabel(): string
    {
        return match ($this) {
            self::OwnStock => 'Stock propio',
            self::Supplier => 'Proveedor',
        };
    }
}
