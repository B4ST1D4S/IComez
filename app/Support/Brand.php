<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Logo de la empresa en todos lados (D-69): tienda, portales, panel y pestaña del navegador.
 * Si la organización subió su propio ícono se usa ese; si no, el logo original de IComez.
 */
class Brand
{
    public function logoUrl(): ?string
    {
        $path = app(CurrentOrganization::class)->get()?->logo_path;

        return filled($path) ? Storage::disk(MediaStorage::DISK)->url($path) : null;
    }

    /** Ícono de la pestaña del navegador. */
    public function faviconUrl(): string
    {
        return $this->logoUrl() ?? asset('favicon.svg');
    }
}
