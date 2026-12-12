<?php

namespace App\Support;

use App\Models\ShippingZone;
use Illuminate\Database\Eloquent\Collection;

/**
 * Textos publicitarios de la tienda: lema, cobertura de entrega y domicilio gratis.
 * El domicilio gratis sale de las zonas de envío activas (Zonas de envío en el panel):
 * si cambias una tarifa, el mensaje cambia solo en toda la tienda.
 */
class StorePromo
{
    public const TAGLINE = 'Tecnología, hogar, juguetes, deporte y mucho más, en un solo lugar.';

    public const DELIVERY = 'Entregamos en Cali, Candelaria, Palmira y alrededores en 1 a 3 días hábiles.';

    /** @var Collection<int, ShippingZone>|null */
    private ?Collection $zones = null;

    /** Descripción de la página (buscadores y vista previa al compartir). */
    public static function description(): string
    {
        return self::TAGLINE.' '.self::DELIVERY;
    }

    /** @return Collection<int, ShippingZone> */
    public function zones(): Collection
    {
        return $this->zones ??= ShippingZone::query()->active()->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * Mensaje corto de domicilio gratis, o null si ninguna zona lo tiene.
     * Ej.: «Domicilio GRATIS en Cali, Palmira y Candelaria» o «Domicilio GRATIS desde $150.000».
     */
    public function freeShippingHeadline(): ?string
    {
        $free = $this->zones()->where('fee', 0);

        if ($free->isNotEmpty()) {
            $names = $free->pluck('name')->map(fn (string $name) => mb_convert_case(mb_strtolower($name), MB_CASE_TITLE))->values();
            $list = $names->count() > 3
                ? $names->take(3)->implode(', ').' y más'
                : $names->join(', ', ' y ');

            return 'Domicilio GRATIS en '.$list;
        }

        $threshold = $this->zones()->where('fee', '>', 0)->whereNotNull('free_shipping_from')->min('free_shipping_from');

        return $threshold !== null ? 'Domicilio GRATIS por compras desde '.Money::format((int) $threshold) : null;
    }

    /**
     * Cuánto le falta al cliente para el domicilio gratis en su zona (null si ya es gratis o no aplica).
     */
    public static function missingForFreeShipping(ShippingZone $zone, int $subtotal): ?int
    {
        if ($zone->fee === 0 || $zone->free_shipping_from === null || $subtotal >= $zone->free_shipping_from) {
            return null;
        }

        return $zone->free_shipping_from - $subtotal;
    }
}
