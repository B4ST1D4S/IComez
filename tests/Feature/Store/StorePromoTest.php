<?php

use App\Models\ShippingZone;
use App\Support\StorePromo;

it('la tienda invita a vender con nosotros, muestra el lema y el domicilio gratis por zona', function () {
    storefrontOrganization();
    ShippingZone::factory()->create(['name' => 'Cali', 'fee' => 0, 'sort_order' => 1]);
    ShippingZone::factory()->create(['name' => 'PALMIRA', 'fee' => 0, 'sort_order' => 2]);
    ShippingZone::factory()->create(['name' => 'Jamundí', 'fee' => 9_000, 'sort_order' => 3]);

    $this->get(route('store.home'))
        ->assertOk()
        ->assertSee('Vende con nosotros')
        ->assertSee('Domicilio GRATIS según tu zona: Cali y Palmira')
        ->assertSee(StorePromo::TAGLINE)
        ->assertSee('<meta name="description" content="'.e(StorePromo::description()).'">', false);
});

it('sin zonas gratis usa el mínimo «gratis desde» y calcula cuánto falta', function () {
    storefrontOrganization();
    $zone = ShippingZone::factory()->create(['name' => 'Cali', 'fee' => 8_000, 'free_shipping_from' => 150_000]);

    expect(app(StorePromo::class)->freeShippingHeadline())->toBe('Domicilio GRATIS por compras desde $150.000 (según tu zona)')
        ->and(StorePromo::missingForFreeShipping($zone, 100_000))->toBe(50_000)
        ->and(StorePromo::missingForFreeShipping($zone, 160_000))->toBeNull();
});

it('al vendedor no se le invita a vender', function () {
    $user = actingAsRole('seller');
    storefrontOrganization();

    $this->actingAs($user)->get(route('store.home'))->assertOk()->assertDontSee('Vende con nosotros en IComez');
});
