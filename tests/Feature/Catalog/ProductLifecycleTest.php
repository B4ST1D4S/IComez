<?php

use App\Domain\Catalog\Actions\ChangeProductStatus;
use App\Domain\Catalog\Actions\CreateQuickProduct;
use App\Domain\Catalog\Actions\UpdateVariantPrice;
use App\Domain\Catalog\CatalogRuleException;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\OfferCostChange;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\VariantPriceChange;
use Spatie\Activitylog\Models\Activity;

/**
 * Crea un producto con la carga rápida.
 *
 * @param  array<string, mixed>  $overrides
 */
function quickProduct(array $overrides = []): Product
{
    return app(CreateQuickProduct::class)->handle(array_merge([
        'name' => 'Audífonos Bluetooth X',
        'category_id' => Category::factory()->withMargin(25)->create()->id,
        'supplier_id' => Supplier::factory()->create()->id,
        'supplier_reference' => 'REF-001',
        'cost' => 105000,
        'cost_tax_rate' => 0,
    ], $overrides), auth()->user());
}

it('la carga rápida crea producto aprobado, variante predeterminada y oferta preferida', function () {
    actingAsRole('purchasing');

    $product = quickProduct()->load('variants.offers');
    $variant = $product->variants->sole();

    expect($product->code)->toBe('PROD-000001')
        ->and($product->status)->toBe(ProductStatus::Approved)
        ->and($product->slug)->toBe('audifonos-bluetooth-x')
        ->and($variant->is_default)->toBeTrue()
        ->and($variant->sku)->toBe('PROD-000001')
        ->and($variant->price)->toBeNull()
        ->and($variant->offers->sole()->code)->toBe('OFE-000001')
        ->and($variant->preferred_offer_id)->toBe($variant->offers->sole()->id)
        ->and(OfferCostChange::query()->count())->toBe(1);
});

it('genera slugs únicos cuando dos productos tienen el mismo nombre', function () {
    actingAsRole('admin');

    expect(quickProduct()->slug)->toBe('audifonos-bluetooth-x')
        ->and(quickProduct()->slug)->toBe('audifonos-bluetooth-x-2');
});

it('un rol sin permiso no puede crear productos', function () {
    actingAsRole('sales');

    quickProduct();
})->throws(CatalogRuleException::class);

it('no publica un producto sin margen definido', function () {
    $user = actingAsRole('admin');
    $product = quickProduct(['category_id' => Category::factory()->create()->id]);
    $product->defaultVariant->forceFill(['price' => 200000])->save();

    expect(fn () => app(ChangeProductStatus::class)->handle($product->fresh(), ProductStatus::Published, $user))
        ->toThrow(CatalogRuleException::class, 'Definir la ganancia');
});

it('no publica si IComez aún no definió si es responsable de IVA', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => null]);
    $product = quickProduct();
    $product->defaultVariant->forceFill(['price' => 200000])->save();

    expect(fn () => app(ChangeProductStatus::class)->handle($product->fresh(), ProductStatus::Published, $user))
        ->toThrow(CatalogRuleException::class, 'responsable de IVA');
});

it('no publica un producto sin precio de venta', function () {
    $user = actingAsRole('admin');

    expect(fn () => app(ChangeProductStatus::class)->handle(quickProduct(), ProductStatus::Published, $user))
        ->toThrow(CatalogRuleException::class, 'Fijar el precio');
});

it('publica cuando cumple las reglas y registra fecha y auditoría', function () {
    $user = actingAsRole('admin');
    $product = quickProduct();
    app(UpdateVariantPrice::class)->handle($product->defaultVariant, 140000, $user);

    $published = app(ChangeProductStatus::class)->handle($product->fresh(), ProductStatus::Published, $user);

    expect($published->status)->toBe(ProductStatus::Published)
        ->and($published->published_at)->not->toBeNull()
        ->and(Activity::query()->where('event', 'status_changed')->count())->toBe(1);
});

it('rechaza transiciones de estado no permitidas', function () {
    $user = actingAsRole('admin');
    $product = Product::factory()->status(ProductStatus::Rejected)->create();

    app(ChangeProductStatus::class)->handle($product, ProductStatus::Published, $user);
})->throws(CatalogRuleException::class, 'No se puede pasar');

it('marketing puede publicar pero no aprobar', function () {
    $user = actingAsRole('marketing');
    $product = Product::factory()->status(ProductStatus::PendingReview)->create();

    app(ChangeProductStatus::class)->handle($product, ProductStatus::Approved, $user);
})->throws(CatalogRuleException::class, 'No tienes permiso');

it('impide fijar un precio por debajo del mínimo sin permiso especial', function () {
    actingAsRole('admin');
    $product = quickProduct(); // costo 105.000, margen 25 % → mínimo 140.000

    $marketing = User::factory()->create(['organization_id' => $product->organization_id]);
    $marketing->givePermissionTo('prices.update');

    app(UpdateVariantPrice::class)->handle($product->defaultVariant, 139000, $marketing);
})->throws(CatalogRuleException::class, 'por debajo del mínimo');

it('permite precio bajo el mínimo con permiso y motivo, y lo deja en el historial', function () {
    $user = actingAsRole('admin');
    $variant = quickProduct()->defaultVariant;

    expect(fn () => app(UpdateVariantPrice::class)->handle($variant, 130000, $user))
        ->toThrow(CatalogRuleException::class, 'motivo');

    app(UpdateVariantPrice::class)->handle($variant, 130000, $user, 'Liquidación de temporada');

    $change = VariantPriceChange::query()->sole();
    expect($variant->fresh()->price)->toBe(130000)
        ->and($change->below_minimum)->toBeTrue()
        ->and($change->minimum_price)->toBe(140000)
        ->and($change->user_id)->toBe($user->id);
});

it('registra el historial cuando cambia el costo de una oferta', function () {
    actingAsRole('admin');
    $offer = quickProduct()->defaultVariant->offers()->sole();

    $offer->update(['cost' => 110000]);

    $last = OfferCostChange::query()->latest('id')->first();
    expect(OfferCostChange::query()->count())->toBe(2)
        ->and($last->old_cost)->toBe(105000)
        ->and($last->new_cost)->toBe(110000);
});

it('hereda margen e IVA de la categoría padre', function () {
    actingAsRole('admin');
    $parent = Category::factory()->withMargin(30, 19)->create();
    $child = Category::factory()->create(['parent_id' => $parent->id]);
    $product = Product::factory()->create(['category_id' => $child->id]);

    expect($product->resolvedMarginPercent())->toBe('30.0000')
        ->and($product->resolvedTaxRate())->toBe('19.00');

    $product->update(['margin_percent' => 40]);
    expect($product->fresh()->resolvedMarginPercent())->toBe('40.0000');
});
