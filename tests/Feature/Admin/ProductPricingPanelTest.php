<?php

use App\Domain\Catalog\Actions\ApplySuggestedPrice;
use App\Domain\Catalog\Actions\SyncProductPhotos;
use App\Domain\Catalog\CatalogRuleException;
use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Category;
use App\Models\OfferCostChange;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SupplierOffer;
use App\Models\VariantPriceChange;
use Livewire\Livewire;

/** Producto con una variante a $29.000 de costo sin IVA, como los de ViralTech. */
function pricedProduct(array $productAttributes = []): Product
{
    $product = Product::factory()->create(array_merge([
        'category_id' => Category::factory()->create(['tax_rate' => '0'])->id,
        'margin_percent' => '30',
    ], $productAttributes));
    $variant = ProductVariant::factory()->priced(29_000)->create(['product_id' => $product->id]);
    $offer = SupplierOffer::factory()->create(['product_variant_id' => $variant->id, 'cost' => 29_000, 'cost_tax_rate' => '0']);
    $variant->forceFill(['preferred_offer_id' => $offer->id])->save();

    return $product->fresh();
}

it('muestra en la ficha el desglose y el precio sugerido', function () {
    actingAsRole('admin', ['is_vat_responsible' => false]);
    $product = pricedProduct();

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->assertOk()
        ->assertSee('Precio y rentabilidad')
        ->assertSee('$41.429')
        ->assertFormSet(['margin_mode' => 'percent', 'pricing.cost' => 29000]);
});

it('guarda el precio de compra en la oferta con historial y la ganancia en pesos', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => false]);
    $product = pricedProduct();
    $offer = $product->defaultVariant->offers()->sole();

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->fillForm([
            'margin_mode' => 'amount',
            'margin_amount' => '8.000',
            'shipping_included' => '5.000',
            'pricing.cost' => '30.000',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $product->refresh();
    $change = OfferCostChange::query()->where('supplier_offer_id', $offer->id)->latest('id')->first();

    expect($product->margin_amount)->toBe(8000)
        ->and($product->margin_percent)->toBeNull()
        ->and($product->shipping_included)->toBe(5000)
        ->and($offer->fresh()->cost)->toBe(30000)
        ->and($change->old_cost)->toBe(29000)
        ->and($change->new_cost)->toBe(30000)
        ->and($change->source)->toBe('manual')
        ->and($change->user_id)->toBe($user->id)
        ->and($product->defaultVariant->price)->toBe(29000);
});

it('el precio publicado solo cambia al aplicar el sugerido y queda en el historial', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => false]);
    $product = pricedProduct();

    expect(app(ApplySuggestedPrice::class)->handle($product, $user))->toBe(1)
        ->and($product->defaultVariant->fresh()->price)->toBe(41429)
        ->and(VariantPriceChange::query()->latest('id')->first()->reason)->toBe('Precio sugerido aplicado')
        ->and(app(ApplySuggestedPrice::class)->handle($product, $user))->toBe(0);
});

it('no aplica precio sugerido sin ganancia definida ni sin permiso', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => false]);
    $product = pricedProduct(['margin_percent' => null]);

    expect(fn () => app(ApplySuggestedPrice::class)->handle($product, $user))->toThrow(CatalogRuleException::class);

    $sales = actingAsRole('sales');
    expect(fn () => app(ApplySuggestedPrice::class)->handle(pricedProduct(), $sales))->toThrow(CatalogRuleException::class, 'permiso');
});

it('la lista de productos muestra compra, sugerido y margen real solo a quien ve costos', function () {
    actingAsRole('admin', ['is_vat_responsible' => false]);
    $product = pricedProduct();

    Livewire::test(ListProducts::class)
        ->assertTableColumnVisible('purchase_cost')
        ->assertTableColumnVisible('real_margin')
        ->assertTableColumnStateSet('real_margin', '0 %', $product)
        ->assertTableColumnHasDescription('defaultVariant.price', 'sugerido $41.429', $product)
        ->assertTableColumnStateSet('purchase_cost', 29000, $product);

    actingAsRole('sales');
    Livewire::test(ListProducts::class)
        ->assertTableColumnHidden('purchase_cost')
        ->assertTableColumnHidden('real_margin');
});

it('publica con precio sugerido usando la ganancia en pesos recién escrita, sin guardar antes', function () {
    actingAsRole('admin', ['is_vat_responsible' => false]);
    $product = pricedProduct(['margin_percent' => null]);
    $product->forceFill(['status' => ProductStatus::Imported])->save();
    $product->defaultVariant->forceFill(['price' => null])->save();

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->fillForm(['margin_mode' => 'amount', 'margin_amount' => '10.000', 'pricing.cost' => '27.000'])
        ->callAction('publishSuggested')
        ->assertHasNoFormErrors();

    $product->refresh();

    expect($product->status)->toBe(ProductStatus::Published)
        ->and($product->margin_amount)->toBe(10_000)
        ->and($product->defaultVariant->price)->toBe(37_000);
});

it('la ficha muestra el resumen al lado y guarda sin perder las fotos ni su orden', function () {
    actingAsRole('admin', ['is_vat_responsible' => false]);
    $product = pricedProduct();
    $first = $product->images()->create(['path' => 'products/a.jpg', 'alt' => 'Frente', 'sort_order' => 1]);
    $product->images()->create(['path' => 'products/b.jpg', 'sort_order' => 2]);

    Livewire::test(EditProduct::class, ['record' => $product->id])
        ->assertOk()
        ->assertSee('Resumen')
        ->assertSee('Precio en la tienda')
        ->assertSee('Suelta varias a la vez')
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->images()->pluck('path')->all())->toBe(['products/a.jpg', 'products/b.jpg'])
        ->and($first->fresh()->alt)->toBe('Frente');
});

it('las fotos se guardan en el orden de la zona de fotos: reordenar, quitar y agregar', function () {
    actingAsRole('admin');
    $product = pricedProduct();
    $front = $product->images()->create(['path' => 'products/a.jpg', 'alt' => 'Frente', 'sort_order' => 1]);
    $product->images()->create(['path' => 'products/b.jpg', 'sort_order' => 2]);
    $product->images()->create(['path' => 'products/c.jpg', 'sort_order' => 3]);

    app(SyncProductPhotos::class)->handle($product, ['products/c.jpg', 'products/new.jpg', 'products/a.jpg']);

    expect($product->images()->pluck('path')->all())->toBe(['products/c.jpg', 'products/new.jpg', 'products/a.jpg'])
        ->and($front->fresh()->alt)->toBe('Frente')
        ->and($front->fresh()->sort_order)->toBe(3);

    app(SyncProductPhotos::class)->handle($product, []);
    expect($product->images()->count())->toBe(0);
});
