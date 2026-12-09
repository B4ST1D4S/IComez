<?php

namespace App\Domain\CatalogSync;

/**
 * Convierte nombres en MAYÚSCULAS del proveedor a un formato legible para la tienda:
 * «MINI PARLANTE WS-887» → «Mini Parlante WS-887». Conserva referencias y siglas.
 */
final class ProductNameFormatter
{
    private const ACRONYMS = ['LED', 'USB', 'TDT', 'DVB', 'HD', 'RGB', 'TV', 'SD', 'GB', 'ANC', 'PC', 'UV', 'AC', 'DC', 'LCD', 'GPS', 'MP3', 'MP4', 'XL', 'XXL'];

    private const LOWERCASE = ['de', 'del', 'con', 'para', 'por', 'y', 'e', 'o', 'u', 'en', 'la', 'el', 'los', 'las', 'a', 'al', 'x', 'sin'];

    public static function format(string $name): string
    {
        $words = preg_split('/(\s+)/u', trim($name), -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
        $index = 0;

        $formatted = array_map(function (string $word) use (&$index): string {
            if (trim($word) === '') {
                return ' ';
            }

            $position = $index++;
            $upper = mb_strtoupper($word);
            $lower = mb_strtolower($word);

            if (preg_match('/\d/u', $word) || in_array($upper, self::ACRONYMS, true)) {
                return $upper;
            }

            if ($position > 0 && in_array($lower, self::LOWERCASE, true)) {
                return $lower;
            }

            return mb_convert_case($lower, MB_CASE_TITLE);
        }, $words);

        return trim((string) preg_replace('/ {2,}/', ' ', implode('', $formatted)));
    }
}
