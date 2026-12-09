<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Regla de redondeo del precio final al público. Siempre redondea hacia arriba. */
enum PriceRounding: string implements HasLabel
{
    case None = 'none';
    case To50 = 'to_50';
    case To100 = 'to_100';
    case To500 = 'to_500';
    case To1000 = 'to_1000';
    case Ending900 = 'ending_900';

    public function getLabel(): string
    {
        return match ($this) {
            self::None => 'Sin redondeo',
            self::To50 => 'Al múltiplo de $50',
            self::To100 => 'Al múltiplo de $100',
            self::To500 => 'Al múltiplo de $500',
            self::To1000 => 'Al múltiplo de $1.000',
            self::Ending900 => 'Terminación en 900 (ej. $156.900)',
        };
    }

    /** Redondea hacia arriba un precio en pesos enteros. */
    public function apply(int $price): int
    {
        if ($price <= 0) {
            return $price;
        }

        return match ($this) {
            self::None => $price,
            self::To50 => self::ceilTo($price, 50),
            self::To100 => self::ceilTo($price, 100),
            self::To500 => self::ceilTo($price, 500),
            self::To1000 => self::ceilTo($price, 1000),
            self::Ending900 => self::ceilTo($price + 100, 1000) - 100,
        };
    }

    private static function ceilTo(int $value, int $step): int
    {
        return intdiv($value + $step - 1, $step) * $step;
    }
}
