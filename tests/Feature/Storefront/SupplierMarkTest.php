<?php

use App\Domain\Codes\SupplierShortCode;
use App\Enums\StoreTheme;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\Supplier;
use App\Support\CurrentOrganization;
use Livewire\Livewire;

beforeEach(function () {
    storefrontOrganization();
});

it('arma la abreviatura con las iniciales sin sufijos legales y la numera dentro de la organización', function () {
    expect(SupplierShortCode::prefix('Viral Tech SAS'))->toBe('VTC')
        ->and(SupplierShortCode::prefix('Distribuidora La Esperanza LTDA'))->toBe('DES')
        ->and(SupplierShortCode::prefix('Importaciones Gómez y Cía S.A.S.'))->toBe('IGM');

    $first = Supplier::factory()->create(['name' => 'Viral Tech SAS']);
    $second = Supplier::factory()->create(['name' => 'Viral Tecnología']);

    expect($first->short_code)->toBe('VTC_01')
        ->and($second->short_code)->toBe('VTC_02');

    // Editable: si se borra, se vuelve a generar.
    $first->update(['short_code' => 'VIRAL_07']);
    expect($first->fresh()->short_code)->toBe('VIRAL_07');
    $first->update(['short_code' => null]);
    expect($first->fresh()->short_code)->toBe('VTC_01');
});

it('la marca de agua del proveedor sale en las tarjetas de los 7 estilos, sin costos', function () {
    $variant = sellableVariant(price: 43_000);
    $code = $variant->costOffer()->supplier->short_code;
    $organization = app(CurrentOrganization::class)->getOrFail();

    foreach (StoreTheme::cases() as $theme) {
        $organization->forceFill(['store_theme' => $theme])->save();

        $this->get(route('store.catalog'))->assertOk()
            ->assertSee('st-supplier-mark', false)
            ->assertSee($code)
            ->assertDontSee('70.000');
    }
});

it('el detalle del pedido en el panel muestra la abreviatura del proveedor de cada producto', function () {
    actingAsRole('admin');
    $variant = sellableVariant();
    $code = $variant->costOffer()->supplier->short_code;
    $order = placeOrder([$variant->id => 1]);

    expect($order->items->first()->supplierShortCode())->toBe($code);

    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])->assertSee($code);
});
