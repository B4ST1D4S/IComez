<?php

use App\Domain\Catalog\Actions\MergeProducts;
use App\Domain\Catalog\CatalogRuleException;
use App\Domain\CatalogSync\CatalogSynchronizer;
use App\Domain\CatalogSync\ExternalProduct;
use App\Enums\AvailabilityStatus;
use App\Enums\ProductStatus;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Suppliers\Pages\ListSuppliers;
use App\Filament\Widgets\RadarWidget;
use App\Models\CatalogSource;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Models\User;
use App\Support\CurrentOrganization;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(fn () => Queue::fake());

it('gana el proveedor más barato aunque otro tenga mejor prioridad, y si se agota sigue el siguiente', function () {
    storefrontOrganization();
    $variant = sellableVariant(29_000);
    $variant->offers()->delete();
    $first = Supplier::factory()->create(['name' => 'Proveedor A', 'priority' => 1]);
    $second = Supplier::factory()->create(['name' => 'Proveedor B', 'priority' => 2]);

    $offerA = SupplierOffer::factory()->create(['product_variant_id' => $variant->id, 'supplier_id' => $first->id, 'cost' => 14_000]);
    $offerB = SupplierOffer::factory()->create(['product_variant_id' => $variant->id, 'supplier_id' => $second->id, 'cost' => 12_500]);
    $variant->forceFill(['preferred_offer_id' => $offerA->id])->save();

    // B es más barato: mejor precio para el cliente, sin importar prioridad ni preferida.
    expect($variant->fresh()->costOffer()?->id)->toBe($offerB->id);

    $offerB->update(['availability_status' => AvailabilityStatus::OutOfStock]);

    expect($variant->fresh()->costOffer()?->id)->toBe($offerA->id)
        ->and($variant->fresh()->isSellable())->toBeTrue();

    $offerB->update(['availability_status' => AvailabilityStatus::Confirmed]);

    expect($variant->fresh()->costOffer()?->id)->toBe($offerB->id);
});

it('a igual costo desempata la prioridad del proveedor y luego la preferida; un costo pendiente nunca gana', function () {
    storefrontOrganization();
    $variant = sellableVariant(29_000);
    $variant->offers()->delete();
    $first = Supplier::factory()->create(['priority' => 1]);
    $second = Supplier::factory()->create(['priority' => 2]);
    $noPriority = Supplier::factory()->create();

    $offerSecond = SupplierOffer::factory()->create(['product_variant_id' => $variant->id, 'supplier_id' => $second->id, 'cost' => 12_500]);
    $offerFirst = SupplierOffer::factory()->create(['product_variant_id' => $variant->id, 'supplier_id' => $first->id, 'cost' => 12_500]);
    SupplierOffer::factory()->create(['product_variant_id' => $variant->id, 'supplier_id' => $noPriority->id, 'cost' => 0, 'cost_pending' => true]);
    $variant->forceFill(['preferred_offer_id' => $offerSecond->id])->save();

    expect($variant->fresh()->costOffer()?->id)->toBe($offerFirst->id);

    $first->update(['priority' => null]);

    expect($variant->fresh()->costOffer()?->id)->toBe($offerSecond->id);
});

it('une productos repetidos: un solo producto con los dos proveedores, fotos y enlace que redirige', function () {
    storefrontOrganization();
    $admin = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->id()]);
    (new RolesAndPermissionsSeeder)->run();
    $admin->assignRole('admin');

    $keep = sellableVariant(29_000, productAttributes: ['name' => 'Termo BSB-544', 'reference' => 'BSB-544', 'slug' => 'termo-bsb-544']);
    $repeated = sellableVariant(29_000, productAttributes: ['name' => 'Termo BSB-544', 'reference' => 'BSB-544', 'slug' => 'termo-bsb-544-2', 'description' => 'Termo infantil']);
    $repeated->product->images()->create(['path' => 'products/x.webp', 'sort_order' => 0]);
    $repeatedOffer = $repeated->preferredOffer;

    $result = app(MergeProducts::class)->handle($keep->product, [$keep->product, $repeated->product], $admin);

    $kept = $keep->product->fresh();
    $old = Product::query()->findOrFail($repeated->product_id);

    expect($result)->toBe(['products' => 1, 'offers' => 1, 'images' => 1])
        ->and($kept->defaultVariant->offers()->count())->toBe(2)
        ->and($repeatedOffer->fresh()->product_variant_id)->toBe($kept->defaultVariant->id)
        ->and($kept->images()->count())->toBe(1)
        ->and($kept->description)->toBe('Termo infantil')
        ->and($old->status)->toBe(ProductStatus::Archived)
        ->and($old->merged_into_id)->toBe($kept->id);

    $this->get('/producto/termo-bsb-544-2?ref=abc')->assertRedirect('/producto/termo-bsb-544?ref=abc')->assertStatus(301);
    $this->get('/tienda?q=BSB-544')->assertOk();
});

it('no une si el repetido tiene inventario propio, y pide permiso', function () {
    storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();
    $admin = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->id()]);
    $admin->assignRole('admin');
    $seller = User::factory()->create(['organization_id' => $admin->organization_id]);
    $seller->assignRole('customer_service');

    $keep = sellableVariant();
    $withStock = sellableVariant(ownStock: 3);

    expect(fn () => app(MergeProducts::class)->handle($keep->product, [$withStock->product], $admin))->toThrow(CatalogRuleException::class, 'inventario propio')
        ->and(fn () => app(MergeProducts::class)->handle($keep->product, [$withStock->product], $seller))->toThrow(CatalogRuleException::class, 'permiso');
});

it('al importar, cada proveedor crea su propio producto aunque la referencia exista, y quedan en «Repetidos»', function () {
    actingAsRole('admin');
    $existing = CatalogSource::factory()->create();
    $other = CatalogSource::factory()->create();

    $first = app(CatalogSynchronizer::class)->createProduct($existing, new ExternalProduct('a1', 'TERMO BSB-544', 'HOGAR', 12_500, null, [], true), null);
    $second = app(CatalogSynchronizer::class)->createProduct($other, new ExternalProduct('b1', 'Termo infantil BSB-544', 'HOGAR', 12_500, null, [], true), null);

    expect($second->product_variant_id)->not->toBe($first->product_variant_id)
        ->and(Product::query()->where('reference', 'BSB-544')->count())->toBe(2);
});

it('el panel muestra los repetidos, el Radar avisa y se unen en lote', function () {
    $admin = actingAsRole('admin');
    Filament::setCurrentPanel('admin');
    $a = sellableVariant(productAttributes: ['name' => 'Termo BSB-544', 'reference' => 'BSB-544'])->product;
    $b = sellableVariant(productAttributes: ['name' => 'Termo BSB-544', 'reference' => 'bsb-544'])->product;
    $single = sellableVariant(productAttributes: ['reference' => 'XY-100'])->product;

    Livewire::test(RadarWidget::class, ['pageFilters' => ['period' => '30d']])->assertSee('2 productos tienen la referencia repetida');

    Livewire::test(ListProducts::class, ['activeTab' => 'duplicates'])
        ->assertCanSeeTableRecords([$a, $b])
        ->assertCanNotSeeTableRecords([$single])
        ->callTableBulkAction('merge', [$a, $b], data: ['target' => $a->id])
        ->assertNotified();

    expect($b->fresh()->merged_into_id)->toBe($a->id)
        ->and($a->fresh()->defaultVariant->offers()->count())->toBe(2);
});

it('la prioridad del proveedor se edita en la tabla de proveedores', function () {
    actingAsRole('admin');
    Filament::setCurrentPanel('admin');
    $supplier = Supplier::factory()->create();

    Livewire::test(ListSuppliers::class)->call('updateTableColumnState', 'priority', (string) $supplier->getKey(), '1');
    expect($supplier->fresh()->priority)->toBe(1);

    Livewire::test(ListSuppliers::class)->call('updateTableColumnState', 'priority', (string) $supplier->getKey(), '');
    expect($supplier->fresh()->priority)->toBeNull();
});
