<?php

namespace App\Support;

use App\Domain\Storefront\StoreThemes;
use App\Enums\ChristmasPalette;
use App\Enums\StorePalette;
use App\Enums\StoreTheme;
use App\Models\Organization;
use App\Models\User;

/**
 * Apariencia de la tienda (ADR-015): paleta del tema claro y modo claro/oscuro.
 * La organización define su paleta y las que puede elegir el cliente registrado; quien
 * no ha iniciado sesión ve la de la organización.
 */
class StoreAppearance
{
    public const MODES = ['light', 'dark', 'system'];

    public function __construct(private Storefront $storefront) {}

    /**
     * Guarda la paleta de la tienda y las que puede elegir el cliente registrado.
     * Se ignoran los valores que no son paletas; sin ninguna marcada, nadie elige.
     *
     * @param  array<int, mixed>  $allowed
     */
    public function saveOrganizationPalettes(Organization $organization, StorePalette $palette, array $allowed): void
    {
        $valid = collect($allowed)
            ->filter(fn ($value) => is_string($value) && StorePalette::tryFrom($value) !== null)
            ->unique()
            ->values()
            ->all();

        $organization->update([
            'store_palette' => $palette,
            'allowed_palettes' => $valid === [] ? null : $valid,
        ]);
    }

    public function organizationPalette(): StorePalette
    {
        $palette = $this->storefront->organization()?->store_palette;

        return $palette instanceof StorePalette ? $palette : StorePalette::default();
    }

    /**
     * Paletas que el cliente registrado puede elegir (incluye siempre la de la tienda).
     * Si el administrador no habilitó otras, el cliente no ve el selector.
     *
     * @return list<StorePalette>
     */
    public function choosablePalettes(): array
    {
        $allowed = collect($this->storefront->organization()->allowed_palettes ?? [])
            ->map(fn (string $value) => StorePalette::tryFrom($value))
            ->filter();

        if ($allowed->isEmpty()) {
            return [];
        }

        return collect(StorePalette::cases())
            ->filter(fn (StorePalette $palette) => $palette === $this->organizationPalette() || $allowed->contains($palette))
            ->values()
            ->all();
    }

    public function canChoose(?User $user): bool
    {
        return $user !== null && count($this->palettesFor($user)) > 1;
    }

    /**
     * Paletas que ve este usuario en el botón de apariencia. El personal con permiso de
     * diseño (storefront.manage) las ve todas para probarlas antes de habilitarlas.
     *
     * @return list<StorePalette>
     */
    public function palettesFor(?User $user): array
    {
        if ($user !== null && $user->can('storefront.manage')) {
            return StorePalette::cases();
        }

        return $user === null ? [] : $this->choosablePalettes();
    }

    /** Paleta que se pinta: la elegida por el usuario (si está permitida) o la de la tienda. */
    public function paletteFor(?User $user): StorePalette
    {
        $chosen = $user?->store_palette !== null ? StorePalette::tryFrom($user->store_palette) : null;

        return $chosen !== null && in_array($chosen, $this->palettesFor($user), true)
            ? $chosen
            : $this->organizationPalette();
    }

    /** Tema visual que se pinta (ADR-019): el de la vista previa del personal o el publicado. */
    public function themeFor(?User $user): StoreTheme
    {
        $organization = $this->storefront->organization();

        return $organization === null ? StoreTheme::Original : app(StoreThemes::class)->themeFor($organization, $user);
    }

    /** Colores del estilo Navidad que eligió la tienda (D-48). */
    public function christmasPalette(): ChristmasPalette
    {
        $palette = $this->storefront->organization()?->christmas_palette;

        return $palette instanceof ChristmasPalette ? $palette : ChristmasPalette::default();
    }

    /** Tema en vista previa (solo para quien la abrió), para mostrar el aviso. */
    public function previewThemeFor(?User $user): ?StoreTheme
    {
        return app(StoreThemes::class)->previewFor($user);
    }

    /** Modo guardado en la cuenta (null = lo decide el dispositivo). */
    public function modeFor(?User $user): ?string
    {
        return in_array($user?->theme_mode, self::MODES, true) ? $user->theme_mode : null;
    }

    public function save(User $user, ?string $palette, ?string $mode): void
    {
        if ($palette !== null) {
            $choice = StorePalette::tryFrom($palette);

            abort_unless($choice !== null && in_array($choice, $this->palettesFor($user), true), 422);

            $user->store_palette = $choice->value;
        }

        if ($mode !== null) {
            abort_unless(in_array($mode, self::MODES, true), 422);

            $user->theme_mode = $mode;
        }

        $user->save();
    }
}
