<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Cómo entrega el proveedor la mercancía a IComez (sección 7.1). */
enum DeliveryMode: string implements HasLabel
{
    case SupplierDelivers = 'supplier_delivers';
    case IcomezPickup = 'icomez_pickup';
    case Carrier = 'carrier';

    public function getLabel(): string
    {
        return match ($this) {
            self::SupplierDelivers => 'Entrega el proveedor',
            self::IcomezPickup => 'Recoge IComez',
            self::Carrier => 'Transportadora',
        };
    }
}
