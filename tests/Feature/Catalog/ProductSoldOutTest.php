<?php

use App\Domain\Catalog\Actions\ToggleProductSoldOut;
use App\Domain\Catalog\CatalogRuleException;
use App\Enums\AvailabilityStatus;
use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Livewire\Store\AddToCart;
use App\Models\Category;
use App\Models\ProductVariant;
use Livewire\Livewire;

/** Producto publicado y vendible, con lo necesario para volver a publicarse. */
function soldOutCandidate(AvailabilityStatus $availability = AvailabilityStatus::ReportedAvailable): ProductVariant
{
    return sellableVariant(availability: $availability, productAttributes: [
        'category_id' => Category::factory()->create(['tax_rate' => '19'])->id,
        'margin_percent' => '30',
    ]);
}

it('el administrador marca un producto como agotado: sigue en la tienda pero no se puede pedir (D-58)', function () {
    actingAsRole('admin');
    $variant = soldOutCandidate();
    $product = $variant->product;

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->assertActionVisible('markSoldOut')
        ->assertActionHidden('removeSoldOut')
        ->callAction('markSoldOut');

    $product->refresh();
    expect($product->status)->toBe(ProductStatus::OutOfStock)
        ->and($product->auto_paused_at)->toBeNull()
        ->and($variant->fresh()->isSellable())->toBeFalse();

    $this->get($product->storeUrl())->assertOk()->assertSee('Agotado');

    Livewire::test(AddToCart::class, ['product' => $product->fresh()])
        ->call('add')
        ->assertNotDispatched('cart-updated');
});

it('«Quitar agotado» lo vuelve a ofrecer (D-58)', function () {
    actingAsRole('admin');
    $variant = soldOutCandidate();
    $product = $variant->product;
    app(ToggleProductSoldOut::class)->markSoldOut($product, auth()->user());

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->assertActionHidden('markSoldOut')
        ->assertActionVisible('removeSoldOut')
        ->callAction('removeSoldOut');

    expect($product->fresh()->status)->toBe(ProductStatus::Published)
        ->and($variant->fresh()->isSellable())->toBeTrue();
});

it('si el proveedor lo agotó en la sincronización, «Quitar agotado» lo deja disponible (D-58)', function () {
    actingAsRole('admin');
    $variant = soldOutCandidate(AvailabilityStatus::OutOfStock);
    $product = $variant->product;

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->assertSee('Agotado en la tienda')
        ->assertActionVisible('removeSoldOut')
        ->callAction('removeSoldOut');

    expect($variant->preferredOffer()->sole()->availability_status)->toBe(AvailabilityStatus::ReportedAvailable)
        ->and($variant->fresh()->isSellable())->toBeTrue()
        ->and($product->fresh()->status)->toBe(ProductStatus::Published);
});

it('sin permiso de ofertas no se reactiva lo que agotó el proveedor (D-58)', function () {
    actingAsRole('marketing');
    $variant = soldOutCandidate(AvailabilityStatus::OutOfStock);

    expect(fn () => app(ToggleProductSoldOut::class)->markAvailable($variant->product, auth()->user()))
        ->toThrow(CatalogRuleException::class);
});

it('quien no puede publicar no ve los botones de agotado (D-58)', function () {
    actingAsRole('customer_service');
    $variant = soldOutCandidate();

    expect(fn () => app(ToggleProductSoldOut::class)->markSoldOut($variant->product, auth()->user()))
        ->toThrow(CatalogRuleException::class);
});

it('la lista muestra «Agotado» también cuando el proveedor lo agotó, y la ficha muestra el proveedor (D-58)', function () {
    actingAsRole('admin');
    $soldOut = soldOutCandidate(AvailabilityStatus::OutOfStock);
    $available = soldOutCandidate();

    Livewire::test(ListProducts::class)
        ->assertTableColumnFormattedStateSet('status', 'Agotado', $soldOut->product)
        ->assertTableColumnFormattedStateSet('status', 'Publicado', $available->product);

    $supplier = $soldOut->preferredOffer()->sole()->supplier;

    Livewire::test(EditProduct::class, ['record' => $soldOut->product_id])
        ->assertSee('Proveedor')
        ->assertSee($supplier->name)
        ->assertSee('Agotada')
        ->assertSee('porque el proveedor no lo tiene');
});

it('sin permiso de ver proveedores la ficha no muestra el proveedor (D-58)', function () {
    actingAsRole('marketing');
    $variant = soldOutCandidate();
    $supplier = $variant->preferredOffer()->sole()->supplier;

    Livewire::test(EditProduct::class, ['record' => $variant->product_id])
        ->assertDontSee($supplier->name);
});
