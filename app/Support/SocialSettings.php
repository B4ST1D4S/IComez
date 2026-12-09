<?php

namespace App\Support;

use App\Enums\StoreTheme;
use App\Models\Organization;

/**
 * Configuración de «Descubre» y de los botones sociales (ADR-020), guardada en
 * organizations.social_settings. Sin configurar: «Descubre» y los botones encendidos, pero en
 * las tarjetas solo salen en «Vitrina Social»; en los demás estilos son opcionales (se marcan
 * en el panel), así el diseño de cada estilo no cambia si no se pide.
 *
 * Los comentarios quedan para la fase 2 (ver ADR-020): no hay botón de comentar todavía.
 */
final class SocialSettings
{
    public const BUTTONS = [
        'like' => 'Me gusta',
        'save' => 'Guardar',
        'share' => 'Compartir',
    ];

    /**
     * Segundos por foto cuando las fotos pasan solas «tipo video» (Vitrina Social y «Descubre»).
     * Se cambia en el panel (Inicio de la tienda → «Botones sociales y Descubre»).
     */
    public const SLIDE_SECONDS_DEFAULT = 2.2;

    /** @var list<float> */
    public const SLIDE_SECONDS_OPTIONS = [1.5, 2.2, 3.0, 4.0, 5.0, 6.0, 8.0];

    public function __construct(private Storefront $storefront) {}

    /** @return array{feed: bool, buttons: array<string, bool>, themes: list<string>, slide_seconds: float} */
    public function all(?Organization $organization = null): array
    {
        $organization ??= $this->storefront->organization();
        $stored = $organization === null ? [] : ($organization->social_settings ?? []);

        return [
            'feed' => (bool) ($stored['feed'] ?? true),
            'buttons' => collect(self::BUTTONS)->mapWithKeys(fn ($label, string $key) => [$key => (bool) ($stored['buttons'][$key] ?? true)])->all(),
            'themes' => array_values(array_intersect(
                $stored['themes'] ?? [StoreTheme::SocialShowcase->value],
                array_map(fn (StoreTheme $theme) => $theme->value, StoreTheme::cases()),
            )),
            'slide_seconds' => self::validSlideSeconds($stored['slide_seconds'] ?? null),
        ];
    }

    /**
     * Milisegundos por foto (lo usan Alpine y el CSS de barras y acercamiento). Un solo valor
     * para todo: tarjetas de Vitrina Social y «Descubre».
     */
    public function slideMs(): int
    {
        return (int) round($this->all()['slide_seconds'] * 1000);
    }

    public function feedEnabled(): bool
    {
        return $this->all()['feed'];
    }

    public function button(string $key): bool
    {
        return $this->all()['buttons'][$key] ?? false;
    }

    /** Los botones salen en las tarjetas y la ficha de este estilo (en Vitrina Social, siempre). */
    public function showsFor(StoreTheme $theme): bool
    {
        $settings = $this->all();

        // En «Vitrina Social» los botones son parte del diseño: salen siempre que estén encendidos.
        $inTheme = $theme === StoreTheme::SocialShowcase || in_array($theme->value, $settings['themes'], true);

        return $inTheme && in_array(true, $settings['buttons'], true);
    }

    /**
     * Normaliza lo que llega del formulario del panel.
     *
     * @param  array<string, mixed>  $data
     * @return array{feed: bool, buttons: array<string, bool>, themes: list<string>, slide_seconds: float}
     */
    public static function normalize(array $data): array
    {
        $valid = array_map(fn (StoreTheme $theme) => $theme->value, StoreTheme::cases());

        return [
            'feed' => (bool) ($data['feed'] ?? false),
            'buttons' => collect(self::BUTTONS)->mapWithKeys(fn ($label, string $key) => [$key => in_array($key, (array) ($data['buttons'] ?? []), true)])->all(),
            'themes' => array_values(array_intersect((array) ($data['themes'] ?? []), $valid)),
            'slide_seconds' => self::validSlideSeconds($data['slide_seconds'] ?? null),
        ];
    }

    /** Solo se aceptan los valores de la lista; cualquier otro vuelve al valor por defecto. */
    private static function validSlideSeconds(mixed $value): float
    {
        $seconds = is_numeric($value) ? (float) $value : self::SLIDE_SECONDS_DEFAULT;

        return in_array($seconds, self::SLIDE_SECONDS_OPTIONS, true) ? $seconds : self::SLIDE_SECONDS_DEFAULT;
    }
}
