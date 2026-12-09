<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Paletas de la tienda (ADR-015). Cada una es un juego de variables CSS en
 * resources/css/app.css (`[data-palette="…"]`) con su versión clara y su versión
 * oscura: fondo, texto, acento, botón, seleccionado, bordes, sombras y difuminados.
 * Todas cumplen el contraste mínimo de lectura (WCAG AA).
 */
enum StorePalette: string implements HasDescription, HasLabel
{
    case Nova = 'nova';
    case Classic = 'classic';
    case Champagne = 'champagne';
    case Mixed = 'mixed';
    case Sage = 'sage';

    public function getLabel(): string
    {
        return match ($this) {
            self::Nova => 'Nova cálida',
            self::Classic => 'IComez clásica',
            self::Champagne => 'Champaña',
            self::Mixed => 'Mixta elegante',
            self::Sage => 'Salvia',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Nova => 'Marfil, tinta y terracota con botón albaricoque. Oscuro: grafito cálido.',
            self::Classic => 'Blanco frío con índigo y cian, la identidad original. Oscuro: noche índigo.',
            self::Champagne => 'Perla, negro y dorado antiguo, con bordes rectos. Lujo sobrio. Oscuro: negro y oro.',
            self::Mixed => 'Rótulos terracota y botones en tinta. Muy sobria. Oscuro: grafito con botón claro.',
            self::Sage => 'Marfil con verde salvia. Natural y tranquila. Oscuro: bosque nocturno.',
        };
    }

    /**
     * Colores para la vista previa del tema claro: fondo, texto, acento y botón.
     *
     * @return array{background: string, text: string, accent: string, button: string}
     */
    public function swatches(): array
    {
        return match ($this) {
            self::Nova => ['background' => '#FAF8F4', 'text' => '#161B26', 'accent' => '#B4501B', 'button' => '#FFD5AA'],
            self::Classic => ['background' => '#F5F7FB', 'text' => '#0C1122', 'accent' => '#5A42E9', 'button' => '#6A5FF5'],
            self::Champagne => ['background' => '#F7F5F0', 'text' => '#121110', 'accent' => '#7E6129', 'button' => '#121110'],
            self::Mixed => ['background' => '#FAF8F4', 'text' => '#161B26', 'accent' => '#B4501B', 'button' => '#161B26'],
            self::Sage => ['background' => '#F8F8F3', 'text' => '#18201B', 'accent' => '#3A6A4B', 'button' => '#3A6A4B'],
        };
    }

    /** Color del texto sobre el botón principal (vista previa del panel). */
    public function buttonText(): string
    {
        return match ($this) {
            self::Nova => '#161B26',
            self::Champagne => '#F3E3BF',
            default => '#FFFFFF',
        };
    }

    /**
     * Muestra de la versión oscura: fondo y acento.
     *
     * @return array{background: string, accent: string}
     */
    public function darkSwatches(): array
    {
        return match ($this) {
            self::Nova => ['background' => '#121014', 'accent' => '#F0A57A'],
            self::Classic => ['background' => '#070B16', 'accent' => '#A39DFF'],
            self::Champagne => ['background' => '#0B0B0C', 'accent' => '#D9B871'],
            self::Mixed => ['background' => '#121014', 'accent' => '#F0A57A'],
            self::Sage => ['background' => '#0E1210', 'accent' => '#9CC9A9'],
        };
    }

    /**
     * Colores del panel de administración (Filament) con la misma identidad de la tienda.
     * «gray» une los neutros del tema claro (50–500) con los del oscuro (600–950), así el
     * panel claro y el oscuro se ven como la tienda en cada modo.
     *
     * @return array{primary: array<int, string>, gray: array<int, string>}
     */
    public function panelColors(): array
    {
        $terracotta = [50 => '#fbe7d9', 100 => '#f8d9c3', 200 => '#f1bf9c', 300 => '#e89a6a', 400 => '#db7a45', 500 => '#c9622a', 600 => '#b4501b', 700 => '#9a4216', 800 => '#7c3513', 900 => '#5e2a10', 950 => '#3f1c0b'];
        $warmGray = [50 => '#faf8f4', 100 => '#f2efea', 200 => '#e6e2db', 300 => '#cfcac1', 400 => '#9a948d', 500 => '#6e6862', 600 => '#57524c', 700 => '#403a35', 800 => '#2c2724', 900 => '#1d1a1a', 950 => '#121014'];

        return match ($this) {
            self::Nova, self::Mixed => ['primary' => $terracotta, 'gray' => $warmGray],
            self::Classic => [
                'primary' => [50 => '#eef0ff', 100 => '#e0e3ff', 200 => '#c6caff', 300 => '#a3a6ff', 400 => '#8180fb', 500 => '#6a5ff5', 600 => '#5a42e9', 700 => '#4c34cd', 800 => '#3e2da5', 900 => '#352b83', 950 => '#211a4f'],
                'gray' => [50 => '#f5f7fb', 100 => '#e9edf5', 200 => '#d3d9e6', 300 => '#aab4c9', 400 => '#7a87a3', 500 => '#56627e', 600 => '#3d4763', 700 => '#2a324a', 800 => '#161c30', 900 => '#0c1122', 950 => '#060914'],
            ],
            self::Champagne => [
                'primary' => [50 => '#f6efdf', 100 => '#eee1c3', 200 => '#e0c995', 300 => '#cdae6c', 400 => '#c9a86a', 500 => '#a1803e', 600 => '#7e6129', 700 => '#67501f', 800 => '#4f3d18', 900 => '#3a2d12', 950 => '#261d0b'],
                'gray' => [50 => '#f7f5f0', 100 => '#efebe3', 200 => '#e2dcd0', 300 => '#c9c1b2', 400 => '#948c80', 500 => '#6c665d', 600 => '#57524a', 700 => '#3a3836', 800 => '#262524', 900 => '#161616', 950 => '#0b0b0c'],
            ],
            self::Sage => [
                'primary' => [50 => '#e8f1ea', 100 => '#d3e5d8', 200 => '#afcdb8', 300 => '#84af92', 400 => '#6fa381', 500 => '#467a59', 600 => '#3a6a4b', 700 => '#30573e', 800 => '#274632', 900 => '#1e3627', 950 => '#122218'],
                'gray' => [50 => '#f8f8f3', 100 => '#eff1ec', 200 => '#e1e5df', 300 => '#c6cec7', 400 => '#8f9a93', 500 => '#6b766f', 600 => '#545e57', 700 => '#36423a', 800 => '#232b26', 900 => '#161c18', 950 => '#0e1210'],
            ],
        };
    }

    /**
     * Difuminados de fondo del panel: [claro, oscuro].
     *
     * @return array{0: string, 1: string}
     */
    public function panelGlow(): array
    {
        return match ($this) {
            self::Nova, self::Mixed => ['rgb(251 217 191 / .55)', 'rgb(201 98 42 / .12)'],
            self::Classic => ['rgb(198 202 255 / .35)', 'rgb(106 95 245 / .1)'],
            self::Champagne => ['rgb(224 201 149 / .3)', 'rgb(201 168 106 / .08)'],
            self::Sage => ['rgb(211 229 216 / .6)', 'rgb(94 145 112 / .12)'],
        };
    }

    public static function default(): self
    {
        return self::Nova;
    }
}
