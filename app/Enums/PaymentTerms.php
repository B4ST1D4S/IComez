<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Forma de pago acordada con el proveedor (sección 7.1). */
enum PaymentTerms: string implements HasLabel
{
    case OnPickup = 'on_pickup';
    case NextDay = 'next_day';
    case Weekly = 'weekly';
    case Prepaid = 'prepaid';
    case Credit = 'credit';

    public function getLabel(): string
    {
        return match ($this) {
            self::OnPickup => 'Al recoger',
            self::NextDay => 'Al día siguiente',
            self::Weekly => 'Semanal',
            self::Prepaid => 'Anticipado',
            self::Credit => 'Crédito',
        };
    }
}
