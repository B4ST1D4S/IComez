<?php

use App\Domain\Catalog\ProductReference;
use App\Domain\CatalogSync\CatalogSynchronizer;
use App\Domain\CatalogSync\ExternalProduct;
use App\Enums\InventoryMovementType;
use App\Models\CatalogSource;
use App\Models\InventoryLot;
use App\Models\InventoryMovement;
use App\Models\Product;
use Illuminate\Support\Facades\Queue;

beforeEach(fn () => Queue::fake());

it('toma la referencia del final del nombre del proveedor', function (string $name, ?string $reference) {
    expect(ProductReference::fromName($name))->toBe($reference);
})->with([
    ['SOPORTE 602-A', '602-A'],
    ['CARRO ELECTRICO A2406-971', 'A2406-971'],
    ['SOPORTE CZ-64339 / V-180', 'CZ-64339 / V-180'],
    ['LAMPARA DE UÑAS MINI803', 'MINI803'],
    ['COMBO RELOJ Y AUDIFONOS 7+1+1 SUIT K02-COMBO', 'K02-COMBO'],
    ['PLATAFORMA DE CARGA', null],
    ['HAPPY NAPPER 160 CM', null],
    ['PARLANTE 2', null],
    ['602-A', null],
]);

it('al importar, el producto guarda la referencia aparte y el nombre no cambia', function () {
    actingAsRole('admin');
    $source = CatalogSource::factory()->create();

    $offer = app(CatalogSynchronizer::class)->createProduct($source, new ExternalProduct('r73qw5qtfj9', 'SOPORTE 602-A', 'HOGAR', 10_000, null, [], true), null);
    $product = Product::query()->findOrFail($offer->variant->product_id);

    expect($product->reference)->toBe('602-A')
        ->and($product->name)->toContain('602-A')
        ->and($offer->supplier_reference)->toBe('r73qw5qtfj9');
});

it('la referencia se puede buscar en el panel y corregir a mano', function () {
    actingAsRole('admin');
    $product = Product::factory()->create(['name' => 'Soporte 602-A', 'reference' => '602-A']);

    $product->update(['reference' => '602-B']);

    expect($product->fresh()->reference)->toBe('602-B');
});

it('un lote pertenece a una variante y los movimientos de inventario pueden indicar su lote', function () {
    $user = actingAsRole('admin');
    $lot = InventoryLot::factory()->expiringOn(now()->subDay()->toDateString())->create(['code' => 'L-2026-01']);

    $movement = InventoryMovement::query()->create([
        'product_variant_id' => $lot->product_variant_id,
        'inventory_lot_id' => $lot->id,
        'type' => InventoryMovementType::Entry,
        'quantity' => $lot->quantity_received,
        'stock_after' => $lot->quantity_received,
        'user_id' => $user->id,
    ]);

    expect($lot->organization_id)->toBe($user->organization_id)
        ->and($lot->variant->lots->pluck('code')->all())->toBe(['L-2026-01'])
        ->and($movement->lot->is($lot))->toBeTrue()
        ->and($lot->isExpired())->toBeTrue();
});

it('los lotes los ve quien ve productos y los registra solo quien mueve inventario', function () {
    $sales = actingAsRole('sales');
    $lot = InventoryLot::factory()->create();

    expect($sales->can('viewAny', InventoryLot::class))->toBe($sales->can('products.view'))
        ->and($sales->can('create', InventoryLot::class))->toBe($sales->can('inventory.adjust'));

    $admin = actingAsRole('admin');

    expect($admin->can('update', $lot))->toBeTrue();
});
