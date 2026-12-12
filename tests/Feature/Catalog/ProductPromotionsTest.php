<?php

use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Catalog\ProductPromotions;
use App\Domain\Pricing\VariantPricing;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\VariantPriceChange;
use Livewire\Livewire;

it('pone en promoción con %, deja el precio antes y la quita volviendo al precio normal', function () {
    $user = actingAsRole('admin');
    $variant = sellableVariant(price: 100_000);
    $promotions = app(ProductPromotions::class);

    $result = $promotions->apply([$variant->product], '20', null, null, $user);

    $variant->refresh();
    expect($result['applied'])->toBe(1)
        ->and($variant->price)->toBe(80_000)
        ->and($variant->compare_at_price)->toBe(100_000)
        ->and($variant->hasActivePromotion())->toBeTrue()
        ->and(VariantPriceChange::query()->where('product_variant_id', $variant->id)->latest('id')->value('reason'))->toBe('Promoción -20 %');

    expect($promotions->remove([$variant->product], $user))->toBe(1);

    $variant->refresh();
    expect($variant->price)->toBe(100_000)
        ->and($variant->compare_at_price)->toBeNull()
        ->and($variant->promotion_percent)->toBeNull();
});

it('nunca baja del costo: ajusta el descuento al precio de equilibrio', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => false]);
    $variant = sellableVariant(price: 119_000, productAttributes: ['margin_percent' => '30']);
    $variant->setRelation('product', $variant->product);
    $floor = app(VariantPricing::class)->breakdown($variant)->breakEvenPrice();

    $result = app(ProductPromotions::class)->apply([$variant->product], '60', null, null, $user);

    expect($result['adjusted'])->toBe(1)
        ->and($variant->fresh()->price)->toBe($floor)
        ->and($floor)->toBeGreaterThanOrEqual(70_000);
});

it('la promoción con fechas empieza y termina sola', function () {
    $user = actingAsRole('admin');
    $variant = sellableVariant(price: 50_000);
    $promotions = app(ProductPromotions::class);

    $result = $promotions->apply([$variant->product], '10', now()->addDay(), now()->addDays(3), $user);

    expect($result['scheduled'])->toBe(1)->and($variant->fresh()->price)->toBe(50_000);

    $this->travel(25)->hours();
    expect($promotions->syncScheduled())->toBe(['started' => 1, 'ended' => 0])
        ->and($variant->fresh()->price)->toBe(45_000);

    $this->travel(3)->days();
    expect($promotions->syncScheduled())->toBe(['started' => 0, 'ended' => 1]);

    $variant->refresh();
    expect($variant->price)->toBe(50_000)->and($variant->compare_at_price)->toBeNull();
});

it('sin permiso de vender bajo el mínimo no se ponen promociones', function () {
    $user = actingAsRole('marketing');
    $variant = sellableVariant(price: 50_000);

    app(ProductPromotions::class)->apply([$variant->product], '10', null, null, $user);
})->throws(CatalogRuleException::class);

it('desde la lista de productos se pone en promoción y se filtra por promoción y rango de precio', function () {
    actingAsRole('admin');
    $cheap = sellableVariant(price: 20_000);
    $expensive = sellableVariant(price: 300_000);

    Livewire::test(ListProducts::class)
        ->callTableBulkAction('promote', [$cheap->product], data: ['percent' => '25'])
        ->assertNotified();

    expect($cheap->fresh()->price)->toBe(15_000);

    Livewire::test(ListProducts::class)
        ->filterTable('on_promotion')
        ->assertCanSeeTableRecords([$cheap->product])
        ->assertCanNotSeeTableRecords([$expensive->product]);

    // Los filtros se recuerdan en la sesión: se quita «En promoción» antes del rango.
    Livewire::test(ListProducts::class)
        ->assertSet('tableFilters.on_promotion.isActive', true)
        ->resetTableFilters()
        ->filterTable('price_range', ['from' => 100_000, 'until' => 500_000])
        ->assertCanSeeTableRecords([$expensive->product])
        ->assertCanNotSeeTableRecords([$cheap->product]);
});

it('ordena la lista por precio, costo, ganancia, margen y proveedor', function () {
    actingAsRole('admin');
    $low = sellableVariant(price: 90_000)->product;
    $high = sellableVariant(price: 150_000)->product;

    Livewire::test(ListProducts::class)
        ->sortTable('defaultVariant.price')
        ->assertCanSeeTableRecords([$low, $high], inOrder: true)
        ->sortTable('defaultVariant.price', 'desc')
        ->assertCanSeeTableRecords([$high, $low], inOrder: true)
        ->sortTable('real_margin', 'desc')
        ->assertCanSeeTableRecords([$high, $low], inOrder: true);

    foreach (['purchase_cost', 'profit_rule', 'supplier_name', 'status', 'brand.name'] as $column) {
        Livewire::test(ListProducts::class)->sortTable($column)->assertOk();
    }
});

it('la ficha del producto muestra el % de descuento y hasta cuándo', function () {
    $user = actingAsRole('admin');
    $variant = sellableVariant(price: 100_000);
    app(ProductPromotions::class)->apply([$variant->product], '20', null, now()->addDays(5), $user);

    $this->get(Product::query()->find($variant->product_id)->storeUrl())
        ->assertOk()
        ->assertSee('-20%')
        ->assertSee('Promoción hasta el');
});
