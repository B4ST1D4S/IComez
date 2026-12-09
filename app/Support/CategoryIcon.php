<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Ícono decorativo de una categoría según su nombre (temas Future Market, Mega Market y
 * Neo Commerce, ADR-019). Solo es presentación: si no reconoce el nombre usa uno genérico.
 */
final class CategoryIcon
{
    /** Palabra clave (sin tildes, en minúscula) → ícono Heroicons. */
    private const KEYWORDS = [
        'tecno' => 'heroicon-o-cpu-chip',
        'celular' => 'heroicon-o-device-phone-mobile',
        'audio' => 'heroicon-o-musical-note',
        'audifono' => 'heroicon-o-musical-note',
        'computa' => 'heroicon-o-computer-desktop',
        'jugue' => 'heroicon-o-puzzle-piece',
        'hogar' => 'heroicon-o-home',
        'cocina' => 'heroicon-o-home',
        'auto' => 'heroicon-o-wrench-screwdriver',
        'belleza' => 'heroicon-o-sparkles',
        'cuidado' => 'heroicon-o-sparkles',
        'barber' => 'heroicon-o-scissors',
        'salud' => 'heroicon-o-heart',
        'bienestar' => 'heroicon-o-heart',
        'deporte' => 'heroicon-o-trophy',
        'moda' => 'heroicon-o-shopping-bag',
        'accesor' => 'heroicon-o-shopping-bag',
        'mascota' => 'heroicon-o-face-smile',
        'oficina' => 'heroicon-o-briefcase',
        'herramienta' => 'heroicon-o-wrench',
    ];

    public static function for(string $name): string
    {
        $normalized = Str::lower(Str::ascii($name));

        foreach (self::KEYWORDS as $keyword => $icon) {
            if (str_contains($normalized, $keyword)) {
                return $icon;
            }
        }

        return 'heroicon-o-squares-2x2';
    }
}
