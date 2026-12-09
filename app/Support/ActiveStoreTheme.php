<?php

namespace App\Support;

use App\Enums\StoreTheme;

/**
 * Tema visual que se pinta en esta petición (ADR-019). Se calcula una sola vez por petición
 * (se guarda en los atributos del request), así cada tarjeta de producto no repite consultas.
 */
final class ActiveStoreTheme
{
    private const KEY = 'icomez.store_theme';

    public static function get(): StoreTheme
    {
        $request = request();
        $cached = $request->attributes->get(self::KEY);

        if ($cached instanceof StoreTheme) {
            return $cached;
        }

        $theme = app(StoreAppearance::class)->themeFor(auth()->user());
        $request->attributes->set(self::KEY, $theme);

        return $theme;
    }
}
