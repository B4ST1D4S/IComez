<?php

namespace App\Support;

/**
 * Formato de pesos colombianos para mostrar: $1.234.567 (sin decimales, ADR-005).
 */
final class Money
{
    public static function format(?int $value): string
    {
        return $value === null ? '—' : '$'.number_format($value, 0, ',', '.');
    }
}
