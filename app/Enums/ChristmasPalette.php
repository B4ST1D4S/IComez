<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Colores del estilo «Navidad» (D-48). Todas llevan oro; cambia el fondo y el color de la
 * cinta. Las variables viven en resources/css/themes.css (`[data-xmas="…"]`).
 */
enum ChristmasPalette: string implements HasDescription, HasLabel
{
    case Burgundy = 'borgona';
    case Red = 'rojo';
    case Pine = 'pino';
    case Midnight = 'noche';

    public static function default(): self
    {
        return self::Burgundy;
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Burgundy => 'Borgoña y oro',
            self::Red => 'Rojo navideño y oro',
            self::Pine => 'Verde pino y oro',
            self::Midnight => 'Noche dorada',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Burgundy => 'Vino profundo con oro brillante. Elegante y cálida.',
            self::Red => 'Rojo carmesí con oro y detalles en verde. La Navidad clásica.',
            self::Pine => 'Verde de pino con oro y cinta roja. Natural y festiva.',
            self::Midnight => 'Azul noche con luces doradas y ámbar. Mágica y sobria.',
        };
    }

    /**
     * Muestra para el panel: fondo, fondo claro, oro y cinta.
     *
     * @return array{deep: string, mid: string, gold: string, ribbon: string}
     */
    public function swatches(): array
    {
        return match ($this) {
            self::Burgundy => ['deep' => '#1d050b', 'mid' => '#6e1427', 'gold' => '#e2bd6b', 'ribbon' => '#8c1a30'],
            self::Red => ['deep' => '#240306', 'mid' => '#a3101f', 'gold' => '#f0c86e', 'ribbon' => '#1f6b3f'],
            self::Pine => ['deep' => '#03170f', 'mid' => '#0f4a32', 'gold' => '#e6c274', 'ribbon' => '#b3172a'],
            self::Midnight => ['deep' => '#06060f', 'mid' => '#211a45', 'gold' => '#f2c66d', 'ribbon' => '#b8741f'],
        };
    }
}
