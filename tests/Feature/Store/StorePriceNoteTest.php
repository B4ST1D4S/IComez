<?php

use App\Models\Organization;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use App\Support\Permissions;

it('la tarjeta y la ficha dicen que el precio es por unidad', function () {
    storefrontOrganization();
    $variant = sellableVariant(price: 105_000);
    auth()->logout();

    $this->blade('<x-store.product-card :product="$product"/>', ['product' => $variant->product])
        ->assertSee('c/u')
        ->assertDontSee('data-admin-cost', false);

    $this->get($variant->product->storeUrl())->assertOk()->assertSee('c/u');
});

it('el administrador ve el costo del proveedor junto al precio en la tarjeta y la ficha', function (string $role) {
    $user = actingAsRole($role);
    $variant = sellableVariant(price: 105_000);
    $variant->product->forceFill(['organization_id' => $user->organization_id])->save();
    $product = Product::query()->find($variant->product_id);

    $this->blade('<x-store.product-card :product="$product"/>', ['product' => $product])
        ->assertSee('data-admin-cost', false)
        ->assertSee('costo '.Money::format(70_000));

    $this->get($product->storeUrl())->assertOk()->assertSee('costo '.Money::format(70_000));
})->with(['admin', Permissions::SUPER_ADMIN]);

it('nadie más ve el costo en la tienda, aunque tenga permiso de costos en el panel', function (?string $role) {
    $user = actingAsRole($role ?? 'admin');
    $variant = sellableVariant(price: 105_000);

    if ($role === null) {
        auth()->logout();
    }

    $product = Product::query()->find($variant->product_id);

    $this->blade('<x-store.product-card :product="$product"/>', ['product' => $product])
        ->assertSee('c/u')
        ->assertDontSee('data-admin-cost', false)
        ->assertDontSee(Money::format(70_000));

    $this->get($product->storeUrl())->assertOk()->assertDontSee('data-admin-cost', false);
})->with(['operations', 'purchasing', 'inventory', 'sales', 'sin sesión' => null]);

it('un administrador de otra organización no ve el costo', function () {
    actingAsRole('admin');
    $variant = sellableVariant(price: 105_000);
    $variant->product->forceFill(['organization_id' => Organization::factory()->create()->id])->save();

    expect(User::query()->find(auth()->id())->canSeeCostsInStore($variant->product->fresh()))->toBeFalse();
});
