<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Filament\Support\Colors\ColorManager;
use Filament\Support\Facades\FilamentColor;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pinta el panel con la paleta de quien inició sesión (ADR-015).
 *
 * Filament calcula los colores al arrancar el panel, antes de abrir la sesión, así que en ese
 * momento no sabe quién es el usuario y siempre usaba la paleta de la tienda. Este middleware
 * corre después de abrir la sesión y vuelve a registrar los colores del panel, ahora sí con la
 * paleta elegida en la cuenta (AdminPanelProvider::colors usa StoreAppearance::paletteFor).
 */
class ApplyPanelColors
{
    public function handle(Request $request, Closure $next): Response
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        if ($panel !== null) {
            app()->forgetInstance(ColorManager::class);
            FilamentColor::clearResolvedInstance(ColorManager::class);
            FilamentColor::register($panel->getColors());
        }

        return $next($request);
    }
}
