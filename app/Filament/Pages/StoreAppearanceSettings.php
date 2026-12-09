<?php

namespace App\Filament\Pages;

use App\Filament\Resources\StoreSections\StoreSectionResource;
use Filament\Pages\Page;

/**
 * Dirección antigua de «Apariencia de la tienda» (ADR-015). La paleta de colores ahora vive en
 * «Diseño de la tienda», junto al estilo y las secciones del inicio; esta página ya no sale en
 * el menú y solo redirige allá, para no romper enlaces guardados.
 */
class StoreAppearanceSettings extends Page
{
    protected static ?string $title = 'Apariencia de la tienda';

    protected static ?string $slug = 'apariencia-tienda';

    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('storefront.manage') ?? false;
    }

    public function mount(): void
    {
        $this->redirect(StoreSectionResource::getUrl());
    }
}
