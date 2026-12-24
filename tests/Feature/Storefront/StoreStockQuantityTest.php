<?php

use App\Domain\Storefront\StoreThemes;
use App\Enums\AvailabilityStatus;
use App\Enums\StoreTheme;
use App\Models\User;
use App\Support\CurrentOrganization;
use Database\Seeders\RolesAndPermissionsSeeder;

/**
 * D-68: con stock propio el cliente ve cuántas unidades hay. «¡Últimas N!» solo cuando de
 * verdad son las únicas (ningún proveedor lo tiene). Lo que reporta el proveedor nunca se cuenta.
 */
beforeEach(function () {
    $this->organization = storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();
});

it('el cliente ve cuántas unidades propias hay en la tarjeta y en la ficha', function () {
    $variant = sellableVariant(ownStock: 12, productAttributes: ['name' => 'Máquina Vgr 001']);

    $this->get(route('store.catalog'))->assertOk()->assertSee('12 en stock')->assertSee('data-stock="12"', false);
    $this->get($variant->product->storeUrl())->assertOk()->assertSee('12 unidades disponibles · entrega inmediata');
});

it('«¡Últimas N!» solo si no hay proveedor que lo tenga', function () {
    $onlyOwn = sellableVariant(ownStock: 2, productAttributes: ['name' => 'Solo en bodega'], availability: AvailabilityStatus::OutOfStock);
    $withSupplier = sellableVariant(ownStock: 2, productAttributes: ['name' => 'También del proveedor']);

    $this->get($onlyOwn->product->storeUrl())->assertOk()->assertSee('¡Últimas 2!');
    $this->get($withSupplier->product->storeUrl())->assertOk()->assertDontSee('¡Últimas')->assertSee('2 unidades disponibles');
});

it('lo que reporta el proveedor nunca se muestra como cantidad', function () {
    $variant = sellableVariant(productAttributes: ['name' => 'Solo proveedor']);
    $variant->preferredOffer->update(['reported_quantity' => 40]);

    $this->get($variant->product->storeUrl())->assertOk()->assertDontSee('data-stock', false)->assertDontSee('40 unidades');
});

it('todos los estilos muestran la cantidad en stock', function (StoreTheme $theme) {
    $admin = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->getOrFail()->id]);
    $admin->assignRole('admin');
    sellableVariant(ownStock: 7, productAttributes: ['name' => 'Con stock']);
    app(StoreThemes::class)->publishTheme($this->organization, $theme, $admin);

    $this->get(route('store.catalog'))->assertOk()->assertSee('data-stock="7"', false);
})->with(fn () => StoreTheme::cases());
