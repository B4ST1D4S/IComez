<?php

use App\Domain\Catalog\Actions\ApplyMarginTiers;
use App\Domain\Catalog\CatalogRuleException;
use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductBulkActions;
use App\Jobs\ApplyMarginTiersJob;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SupplierOffer;
use App\Support\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/** Producto importado de proveedor, sin precio, con el costo por unidad indicado. */
function tieredProduct(int $cost): Product
{
    $product = Product::factory()->create([
        'category_id' => Category::factory()->create(['tax_rate' => '0'])->id,
        'status' => ProductStatus::Imported,
    ]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
    $offer = SupplierOffer::factory()->create(['product_variant_id' => $variant->id, 'cost' => $cost, 'cost_tax_rate' => '0']);
    $variant->forceFill(['preferred_offer_id' => $offer->id])->save();

    return $product->fresh();
}

beforeEach(function () {
    $this->user = actingAsRole('admin', ['is_vat_responsible' => false, 'price_rounding' => 'to_1000']);
    Filament::setCurrentPanel('admin');
});

it('pone a cada producto la ganancia de su rango de costo y el precio redondeado a $1.000', function () {
    $cheap = tieredProduct(2_859);
    $middle = tieredProduct(14_101);
    $expensive = tieredProduct(252_000);

    $result = app(ApplyMarginTiers::class)->handle([$cheap, $middle, $expensive], ApplyMarginTiers::DEFAULT_TIERS, $this->user);

    expect($result['priced'])->toBe(3)
        ->and($cheap->fresh()->margin_percent)->toBe('62.0000')
        ->and($cheap->fresh()->defaultVariant->price)->toBe(8_000)
        ->and($middle->fresh()->defaultVariant->price)->toBe(33_000)
        ->and($expensive->fresh()->margin_percent)->toBe('35.0000')
        ->and($expensive->fresh()->defaultVariant->price)->toBe(388_000)
        ->and($cheap->fresh()->status)->toBe(ProductStatus::Imported);
});

it('con escalón protegido, uno que cuesta más nunca queda más barato que uno del rango anterior', function () {
    $justBelow = tieredProduct(99_999);
    $justAbove = tieredProduct(100_000);
    $unprotected = tieredProduct(100_000);

    $result = app(ApplyMarginTiers::class)->handle([$justBelow, $justAbove], ApplyMarginTiers::DEFAULT_TIERS, $this->user);
    app(ApplyMarginTiers::class)->handle([$unprotected], ApplyMarginTiers::DEFAULT_TIERS, $this->user, protectSteps: false);

    expect($justBelow->fresh()->defaultVariant->price)->toBe(182_000)
        ->and($justAbove->fresh()->defaultVariant->price)->toBe(182_000)
        ->and((float) $justAbove->fresh()->margin_percent)->toBeGreaterThan(38.0)->toBeLessThan(45.1)
        ->and($result['protected'])->toBe(1)
        ->and($unprotected->fresh()->defaultVariant->price)->toBe(162_000);
});

it('desde Productos aplica los rangos editados y publica los que se pueden publicar', function () {
    $ready = tieredProduct(10_000);
    $withoutCategory = tieredProduct(10_000);
    $withoutCategory->forceFill(['category_id' => null])->save();

    Livewire::test(ListProducts::class)
        ->callTableBulkAction('marginTiers', [$ready, $withoutCategory], data: [
            'tiers' => [['from' => 0, 'percent' => '50'], ['from' => 50_000, 'percent' => '40']],
            'protect_steps' => true,
            'publish' => true,
        ])
        ->assertNotified();

    expect($ready->fresh()->defaultVariant->price)->toBe(20_000)
        ->and($ready->fresh()->status)->toBe(ProductStatus::Published)
        ->and($withoutCategory->fresh()->defaultVariant->price)->toBe(20_000)
        ->and($withoutCategory->fresh()->status)->not->toBe(ProductStatus::Published);
});

it('una selección grande se aplica en segundo plano', function () {
    Queue::fake();
    $products = collect(range(1, ProductBulkActions::MARGIN_TIERS_NOW_LIMIT + 1))->map(fn () => tieredProduct(4_000));

    Livewire::test(ListProducts::class)
        ->callTableBulkAction('marginTiers', $products, data: ['tiers' => ApplyMarginTiers::DEFAULT_TIERS, 'protect_steps' => true, 'publish' => false])
        ->assertNotified('Aplicando la ganancia a '.$products->count().' productos');

    expect($products->first()->fresh()->defaultVariant->price)->toBeNull();

    $job = null;
    Queue::assertPushed(ApplyMarginTiersJob::class, function (ApplyMarginTiersJob $pushed) use (&$job) {
        $job = $pushed;

        return true;
    });

    auth()->logout();
    app(CurrentOrganization::class)->forget();
    app()->call([$job, 'handle']);

    expect(Product::query()->withoutGlobalScopes()->whereNotNull('margin_percent')->count())->toBe($products->count())
        ->and($products->first()->defaultVariant()->withoutGlobalScopes()->first()->price)->toBe(11_000);
});

it('valida los rangos y exige permiso de precios', function () {
    expect(fn () => ApplyMarginTiers::normalizeTiers([['from' => 1_000, 'percent' => '50']]))->toThrow(CatalogRuleException::class, '$0')
        ->and(fn () => ApplyMarginTiers::normalizeTiers([['from' => 0, 'percent' => '120']]))->toThrow(CatalogRuleException::class, '95');

    $purchasing = actingAsRole('purchasing');

    expect(fn () => app(ApplyMarginTiers::class)->handle([], ApplyMarginTiers::DEFAULT_TIERS, $purchasing))->toThrow(CatalogRuleException::class, 'permiso');

    Livewire::test(ListProducts::class)->assertTableBulkActionHidden('marginTiers');
});
