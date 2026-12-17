<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Temas visuales de la tienda (ADR-019). Un tema cambia la forma (encabezado, tarjetas,
 * portada, catálogo, ficha y pedido vivo); los colores siguen siendo los de la paleta
 * (ADR-015), así que todo tema se combina con cualquier paleta en claro y oscuro.
 *
 * El tema Original no agrega ningún estilo: es exactamente el diseño de siempre. Los demás
 * viven en resources/css/themes.css (`[data-theme="…"]`) y en unos pocos bloques de
 * presentación que solo se pintan con su tema. Ninguno toca la lógica de la tienda.
 */
enum StoreTheme: string implements HasDescription, HasLabel
{
    case Original = 'original';
    case FutureMarket = 'future';
    case PremiumStore = 'premium';
    case MegaMarket = 'mega';
    case NeoCommerce = 'neo';
    case BlackFriday = 'blackfriday';
    case SocialShowcase = 'social';
    case Christmas = 'navidad';
    case Trust = 'confianza';

    /** Versión del diseño de cada tema: sube cuando cambia su hoja de estilos. */
    public const VERSION = '2.2';

    public function getLabel(): string
    {
        return match ($this) {
            self::Original => 'IComez Original',
            self::FutureMarket => 'Future Market',
            self::PremiumStore => 'Premium Store',
            self::MegaMarket => 'Mega Market',
            self::NeoCommerce => 'Neo Commerce',
            self::BlackFriday => 'Black Friday',
            self::SocialShowcase => 'Vitrina Social',
            self::Christmas => 'Navidad Premium',
            self::Trust => 'Vitrina Confianza',
        };
    }

    public function number(): string
    {
        return match ($this) {
            self::Original => '01',
            self::FutureMarket => '02',
            self::PremiumStore => '03',
            self::MegaMarket => '04',
            self::NeoCommerce => '05',
            self::BlackFriday => '06',
            self::SocialShowcase => '07',
            self::Christmas => '08',
            self::Trust => '09',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Original => 'El diseño actual de IComez, intacto. Siempre se puede volver a él.',
            self::FutureMarket => 'Futurista y oscuro: vidrio, neón animado, portada 3D con productos flotando y tarjetas tipo consola.',
            self::PremiumStore => 'Lujo editorial: portada partida con una sola foto protagonista, letra serif, foto vertical y segunda foto al pasar.',
            self::MegaMarket => 'Marketplace de gran volumen: menú de categorías, banner con accesos, tarjetas con «Antes», «Ahorras» y compra rápida.',
            self::NeoCommerce => 'Campaña tipo marca deportiva: tipografía gigante, fotos a sangre con el texto encima y carruseles.',
            self::BlackFriday => 'Temporada de ofertas con estilo neón: violeta profundo y verde lima, títulos en 3D y letra pixelada, oferta estrella en vidrio, «Ahorras $», cuenta regresiva real y franja de ofertas.',
            self::SocialShowcase => 'Catálogo tipo red social: historias de categorías, tarjetas verticales a pantalla, me gusta, guardar y compartir sobre la foto; al tocar un producto se abre en el feed «Descubre».',
            self::Christmas => 'Temporada navideña de lujo: nieve que cae de verdad, copos dorados con brillo, esferas que se mecen, luces que bajan, letra manuscrita en oro y cuenta regresiva a Navidad. Colores: borgoña, rojo, verde pino o noche, siempre con oro.',
            self::Trust => 'Limpio y claro, estilo iPhone: de entrada muestra ofertas, lo que está en tendencia y lo nuevo, con buscador grande, accesos rápidos, sellos de compra segura y WhatsApp siempre a la mano.',
        };
    }

    /** Para qué tipo de tienda conviene. */
    public function bestFor(): string
    {
        return match ($this) {
            self::Original => 'La identidad de siempre.',
            self::FutureMarket => 'Tecnología, gadgets y fichas técnicas.',
            self::PremiumStore => 'Proyectar exclusividad y confianza.',
            self::MegaMarket => 'Encontrar rápido entre miles de referencias.',
            self::NeoCommerce => 'Campañas, novedades y productos virales.',
            self::BlackFriday => 'Black Friday, Cyber Monday y liquidaciones.',
            self::SocialShowcase => 'Vender desde el celular a un público joven y de redes.',
            self::Christmas => 'Diciembre: regalos, Novenas y temporada navideña.',
            self::Trust => 'Tienda nueva que necesita generar confianza y vender desde el primer vistazo.',
        };
    }

    /** Temas que se ven siempre en oscuro (su diseño depende del fondo negro). */
    public function forcesDark(): bool
    {
        return in_array($this, [self::FutureMarket, self::BlackFriday, self::Christmas], true);
    }

    /** @return list<string> */
    public function highlights(): array
    {
        return match ($this) {
            self::Original => ['Diseño actual', 'Botones píldora', 'Sombras suaves'],
            self::FutureMarket => ['Oscuro + neón', 'Portada 3D', 'Bento destacado'],
            self::PremiumStore => ['Portada partida', 'Serif', 'Foto al pasar'],
            self::MegaMarket => ['Menú de categorías', 'Ahorras $', 'Lista en celular'],
            self::NeoCommerce => ['Tipografía XL', 'Foto a sangre', 'Carruseles'],
            self::BlackFriday => ['Neón violeta y lima', 'Oferta estrella', 'Cuenta regresiva'],
            self::SocialShowcase => ['Historias', 'Tarjetas verticales', 'Me gusta y guardar'],
            self::Christmas => ['Nieve en movimiento', 'Oro con brillo', '4 combinaciones de color'],
            self::Trust => ['Ofertas de entrada', 'Compra segura', 'Estilo iPhone'],
        };
    }
}
