<?php

namespace App\Domain\Catalog;

/**
 * Referencia o modelo del producto (p. ej. «602-A», «V-1676», «A2406-685»).
 *
 * Algunos proveedores (vercatalogo) no la envían en un campo aparte: la escriben al final del
 * nombre. Se toma de ahí como sugerencia; el equipo la puede corregir en la ficha y una
 * corrección manual nunca se pisa.
 */
final class ProductReference
{
    public const MAX_LENGTH = 80;

    /**
     * Una pieza de referencia: letras, números y separadores (- / . +), con al menos un número,
     * y que no sea solo un número corto (evita tomar «2» o «30» de una medida).
     */
    private const TOKEN = '[\p{L}\d][\p{L}\d\-\/.+]*';

    public static function fromName(string $name): ?string
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));

        if (preg_match('/(?:^|\s)('.self::TOKEN.'(?:\s?\/\s?'.self::TOKEN.')*)$/u', $name, $match) !== 1) {
            return null;
        }

        $reference = rtrim($match[1], '-/.');

        if ($reference === $name || ! self::looksLikeReference($reference)) {
            return null;
        }

        return mb_substr($reference, 0, self::MAX_LENGTH);
    }

    private static function looksLikeReference(string $candidate): bool
    {
        if (preg_match('/\d/u', $candidate) !== 1) {
            return false;
        }

        $isOnlyDigits = preg_match('/^\d+$/u', $candidate) === 1;

        return ! $isOnlyDigits || strlen($candidate) >= 3;
    }
}
