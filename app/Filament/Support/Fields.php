<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;

/**
 * Campos reutilizables del panel con el formato colombiano.
 */
final class Fields
{
    /** Monto en pesos enteros con separador de miles. Guarda un entero. */
    public static function money(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->prefix('$')
            ->mask(RawJs::make('$money($input, \',\', \'.\', 0)'))
            ->stripCharacters('.')
            ->numeric()
            ->minValue(0)
            ->maxValue(999_999_999_999)
            ->dehydrateStateUsing(fn ($state) => filled($state) ? (int) $state : null);
    }

    /** Porcentaje entre 0 y 99,99. */
    public static function percent(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->suffix('%')
            ->numeric()
            ->minValue(0)
            ->maxValue(99.99)
            ->step(0.01);
    }

    /** Tarifas de IVA vigentes en Colombia. */
    public static function taxRate(string $name, string $label): Select
    {
        return Select::make($name)
            ->label($label)
            ->options([
                '19.00' => '19 % (general)',
                '5.00' => '5 %',
                '0.00' => '0 % (exento o excluido)',
            ])
            ->placeholder('Sin definir')
            ->native(false);
    }

    /** Formato de pesos para mostrar: $1.234.567 */
    public static function cop(?int $value): string
    {
        return $value === null ? '—' : '$'.number_format($value, 0, ',', '.');
    }
}
