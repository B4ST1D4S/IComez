<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Bloques con los que el administrador arma el inicio de la tienda (ADR-015).
 * Los de productos se llenan solos con el catálogo publicado (nunca con costos).
 */
enum StoreSectionType: string implements HasDescription, HasIcon, HasLabel
{
    case Hero = 'hero';
    case Banner = 'banner';
    case Benefits = 'benefits';
    case Categories = 'categories';
    case OnSale = 'on_sale';
    case NewArrivals = 'new_arrivals';
    case Trending = 'trending';
    case Featured = 'featured';
    case Category = 'category';
    case Manual = 'manual';

    public function getLabel(): string
    {
        return match ($this) {
            self::Hero => 'Portada principal',
            self::Banner => 'Banner de promoción',
            self::Benefits => 'Franja de beneficios',
            self::Categories => 'Categorías',
            self::OnSale => 'Promociones (con precio antes)',
            self::NewArrivals => 'Recién llegados',
            self::Trending => 'Lo más vendido / tendencia',
            self::Featured => 'Destacados',
            self::Category => 'Productos de una categoría',
            self::Manual => 'Productos elegidos a mano',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Hero => 'Título grande, texto, botón e imagen al inicio de la página.',
            self::Banner => 'Imagen horizontal con mensaje y botón (ej. «Black Friday», «Envío gratis»).',
            self::Benefits => 'Pagas al confirmar, entrega local, formas de pago y atención.',
            self::Categories => 'Accesos rápidos a las categorías principales.',
            self::OnSale => 'Productos que tienen «precio antes» mayor al precio actual.',
            self::NewArrivals => 'Los últimos productos publicados.',
            self::Trending => 'Los más pedidos en los últimos 30 días.',
            self::Featured => 'Productos marcados como destacados.',
            self::Category => 'Los productos de la categoría que elijas.',
            self::Manual => 'Tú eliges los productos y su orden.',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Hero => Heroicon::OutlinedSparkles,
            self::Banner => Heroicon::OutlinedMegaphone,
            self::Benefits => Heroicon::OutlinedShieldCheck,
            self::Categories => Heroicon::OutlinedSquares2x2,
            self::OnSale => Heroicon::OutlinedTag,
            self::NewArrivals => Heroicon::OutlinedGift,
            self::Trending => Heroicon::OutlinedFire,
            self::Featured => Heroicon::OutlinedStar,
            self::Category => Heroicon::OutlinedFolder,
            self::Manual => Heroicon::OutlinedHandRaised,
        };
    }

    /** Muestra productos (usa el límite de cantidad). */
    public function showsProducts(): bool
    {
        return in_array($this, [self::OnSale, self::NewArrivals, self::Trending, self::Featured, self::Category, self::Manual], true);
    }

    /** Admite imagen propia. */
    public function hasImage(): bool
    {
        return in_array($this, [self::Hero, self::Banner], true);
    }

    /** Título sugerido cuando el administrador lo deja vacío. */
    public function defaultTitle(): ?string
    {
        return match ($this) {
            self::Hero => 'Tecnología y más, con entrega a tu puerta.',
            self::Categories => 'Explora por categoría',
            self::OnSale => 'Promociones',
            self::NewArrivals => 'Recién llegados',
            self::Trending => 'Lo más pedido',
            self::Featured => 'Destacados',
            default => null,
        };
    }

    /** Rótulo pequeño sugerido sobre el título. */
    public function defaultEyebrow(): ?string
    {
        return match ($this) {
            self::Hero => 'Directo del importador',
            self::OnSale => 'Por tiempo limitado',
            self::NewArrivals => 'Novedades',
            self::Trending => 'Tendencia',
            self::Featured => 'Selección IComez',
            self::Categories => 'Catálogo',
            default => null,
        };
    }
}
