<?php

use App\Domain\Catalog\Actions\BulkUpdateProducts;
use App\Domain\CatalogSync\CatalogSyncException;
use App\Domain\CatalogSync\CatalogSynchronizer;
use App\Domain\CatalogSync\ExternalProduct;
use App\Domain\CatalogSync\ImportCatalogItems;
use App\Enums\AvailabilityStatus;
use App\Enums\CatalogChangeType;
use App\Enums\ProductStatus;
use App\Filament\Resources\CatalogChanges\Pages\ListCatalogChanges;
use App\Filament\Resources\CatalogSourceItems\CatalogSourceItemResource;
use App\Filament\Resources\CatalogSourceItems\Pages\ListCatalogSourceItems;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Jobs\CategorizeCatalogItemsJob;
use App\Models\CatalogChange;
use App\Models\CatalogSource;
use App\Models\CatalogSourceCategory;
use App\Models\CatalogSourceItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\SupplierOffer;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\Spreadsheet;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(fn () => Queue::fake());

function external(string $id, int $cost, string $category = 'JUGUETERIA', bool $visible = true): ExternalProduct
{
    return new ExternalProduct($id, "PRODUCTO {$id}", $category, $cost, null, [], $visible);
}

function sourceImporting(string $category = 'JUGUETERIA'): CatalogSource
{
    $source = CatalogSource::factory()->create();
    (new CatalogSourceCategory(['external_name' => $category]))->forceFill(['catalog_source_id' => $source->id, 'import_enabled' => true])->save();

    return $source;
}

it('anota cada novedad producto por producto y guarda lo que publica el proveedor', function () {
    $user = actingAsRole('purchasing');
    $source = sourceImporting();
    $sync = app(CatalogSynchronizer::class);

    $sync->sync($source, [external('A', 10_000), external('B', 20_000), external('C', 30_000), external('Z', 5_000, 'HOGAR')], user: $user);

    // Primera lectura: crea los elegidos; lo de categorías no elegidas no se anuncia como nuevo.
    expect(CatalogChange::query()->where('type', CatalogChangeType::Created)->count())->toBe(3)
        ->and(CatalogChange::query()->where('type', CatalogChangeType::Discovered)->count())->toBe(0)
        ->and(CatalogSourceItem::query()->count())->toBe(4)
        ->and(CatalogSourceItem::query()->where('external_id', 'Z')->value('supplier_offer_id'))->toBeNull();

    // Segunda: A sube, B baja, C se agota (no llega), aparece Y en otra categoría.
    $result = $sync->sync($source, [external('A', 12_500), external('B', 18_000), external('Z', 5_000, 'HOGAR'), external('Y', 7_000, 'HOGAR')]);

    $up = CatalogChange::query()->where('type', CatalogChangeType::CostUp)->sole();

    expect($up->old_cost)->toBe(10_000)
        ->and($up->new_cost)->toBe(12_500)
        ->and($up->costChangePercent())->toBe('25.0')
        ->and($up->product_id)->not->toBeNull()
        ->and(CatalogChange::query()->where('type', CatalogChangeType::CostDown)->sole()->external_id)->toBe('B')
        ->and(CatalogChange::query()->where('type', CatalogChangeType::OutOfStock)->sole()->external_id)->toBe('C')
        ->and(CatalogChange::query()->where('type', CatalogChangeType::Discovered)->sole()->external_id)->toBe('Y')
        ->and($result->runId)->not->toBeNull()
        ->and($result->noveltyCount())->toBe(4)
        ->and(CatalogSourceItem::query()->where('external_id', 'C')->value('is_visible'))->toBeFalse();

    // Tercera: C vuelve.
    $sync->sync($source, [external('A', 12_500), external('B', 18_000), external('C', 30_000), external('Z', 5_000, 'HOGAR'), external('Y', 7_000, 'HOGAR')]);

    expect(CatalogChange::query()->where('type', CatalogChangeType::BackInStock)->sole()->external_id)->toBe('C')
        ->and(SupplierOffer::query()->where('supplier_reference', 'C')->value('availability_status'))->toBe(AvailabilityStatus::ReportedAvailable);
});

it('importa a mano productos sueltos del proveedor en la categoría elegida, sin duplicar', function () {
    $user = actingAsRole('purchasing');
    $home = Category::factory()->create(['name' => 'Hogar', 'slug' => 'hogar']);
    $item = CatalogSourceItem::factory()->create(['name' => 'LAMPARA LED DE MESA', 'unit_cost' => 15_000]);

    $created = app(ImportCatalogItems::class)->handle([$item], $home, $user);
    $again = app(ImportCatalogItems::class)->handle([$item->fresh()], $home, $user);

    $product = Product::query()->sole();

    expect($created)->toBe(1)
        ->and($again)->toBe(0)
        ->and($product->status)->toBe(ProductStatus::Imported)
        ->and($product->category_id)->toBe($home->id)
        ->and($product->defaultVariant->offers()->sole()->cost)->toBe(15_000)
        ->and($item->fresh()->supplier_offer_id)->not->toBeNull();
});

it('no deja importar productos de proveedores sin permiso', function () {
    $user = actingAsRole('marketing');
    $item = CatalogSourceItem::factory()->create();

    app(ImportCatalogItems::class)->handle([$item], null, $user);
})->throws(CatalogSyncException::class);

it('actualiza productos desde Excel y reporta cada fila con problema', function () {
    $user = actingAsRole('admin');
    $toys = Category::factory()->create(['name' => 'Juguetes', 'slug' => 'juguetes']);
    $variant = sellableVariant(119_000);
    $product = $variant->product;

    $report = app(BulkUpdateProducts::class)->fromRows([
        ['codigo' => $product->code, 'nombre' => 'Nombre nuevo', 'categoria' => 'juguetes', 'precio' => '$ 129.900', 'destacado' => 'Sí'],
        ['codigo' => 'PRD-99999', 'precio' => '1000'],
        ['codigo' => $product->code, 'categoria' => 'No existe'],
        ['codigo' => ''],
    ], $user);

    $product->refresh();

    expect($report['updated'])->toBe(1)
        ->and($report['errors'])->toHaveCount(3)
        ->and($report['errors'][0])->toContain('PRD-99999')
        ->and($product->name)->toBe('Nombre nuevo')
        ->and($product->category_id)->toBe($toys->id)
        ->and($product->is_featured)->toBeTrue()
        ->and($product->defaultVariant->price)->toBe(129_900)
        ->and($variant->priceChanges()->count())->toBe(1);
});

it('lee de vuelta lo que exporta (xlsx) con encabezados sin tildes', function () {
    $path = tempnam(sys_get_temp_dir(), 'icz').'.xlsx';
    $response = Spreadsheet::download('prueba', ['Código', 'Precio'], [['PRD-00001', 1000]]);

    ob_start();
    $response->sendContent();
    file_put_contents($path, ob_get_clean());

    expect(Spreadsheet::read($path, 'xlsx'))->toBe([['codigo' => 'PRD-00001', 'precio' => '1000']]);

    @unlink($path);
});

it('el panel muestra las novedades con pestañas y las marca como revisadas en lote', function () {
    actingAsRole('purchasing');
    Filament::setCurrentPanel('admin');
    $changes = CatalogChange::factory()->count(3)->create();

    Livewire::test(ListCatalogChanges::class)
        ->assertCanSeeTableRecords($changes)
        ->callTableBulkAction('markReviewed', $changes)
        ->assertNotified();

    expect(CatalogChange::query()->whereNull('reviewed_at')->count())->toBe(0);

    Livewire::test(ListCatalogChanges::class)->assertCanNotSeeTableRecords($changes);
});

it('el módulo abre de entrada en «Sin categoría» con su conteo y la categoría se elige en la fila', function () {
    actingAsRole('purchasing');
    Filament::setCurrentPanel('admin');
    $toys = Category::factory()->create(['name' => 'Juguetes', 'slug' => 'juguetes']);
    $items = CatalogSourceItem::factory()->count(2)->create(['external_category' => 'JUGUETERIA']);

    Livewire::test(ListCatalogSourceItems::class)
        ->assertSet('activeTab', 'without_category')
        ->assertSeeHtml('icz-card-count')
        ->assertCanSeeTableRecords($items)
        ->call('updateTableColumnState', 'icomez_category', (string) $items[0]->getKey(), $toys->id)
        ->assertNotified();

    expect(Product::query()->sole()->category_id)->toBe($toys->id)
        ->and($items[0]->fresh()->supplier_offer_id)->not->toBeNull();
});

it('asigna categoría en lote, importa y recuerda la categoría del proveedor para lo nuevo', function () {
    actingAsRole('purchasing');
    Filament::setCurrentPanel('admin');
    $toys = Category::factory()->create(['name' => 'Juguetes', 'slug' => 'juguetes']);
    $items = CatalogSourceItem::factory()->count(2)->create(['external_category' => 'JUGUETERIA']);
    $source = $items[0]->source;
    $items[1]->forceFill(['catalog_source_id' => $source->id])->save();

    Livewire::test(ListCatalogSourceItems::class)
        ->callTableBulkAction('categorize', $items, data: ['category_id' => $toys->id, 'remember' => true])
        ->assertNotified();

    $mapping = CatalogSourceCategory::query()->where('catalog_source_id', $source->id)->where('external_name', 'JUGUETERIA')->sole();

    expect(Product::query()->where('category_id', $toys->id)->count())->toBe(2)
        ->and($mapping->category_id)->toBe($toys->id)
        ->and($mapping->import_enabled)->toBeTrue()
        ->and(CatalogSourceItem::query()->withoutCategory()->count())->toBe(0);

    // Lo nuevo de esa categoría del proveedor llega solo a Juguetes.
    app(CatalogSynchronizer::class)->sync($source->fresh(), [external('NUEVO-1', 9_000)], isComplete: false);

    expect(Product::query()->where('category_id', $toys->id)->count())->toBe(3);
});

it('una selección grande se organiza en segundo plano para no cortar la petición', function () {
    actingAsRole('purchasing');
    Filament::setCurrentPanel('admin');
    $toys = Category::factory()->create(['name' => 'Juguetes', 'slug' => 'juguetes']);
    $source = sourceImporting();
    $items = CatalogSourceItem::factory()->count(CatalogSourceItemResource::CATEGORIZE_NOW_LIMIT + 1)
        ->create(['catalog_source_id' => $source->id, 'external_category' => 'JUGUETERIA']);

    Livewire::test(ListCatalogSourceItems::class)
        ->callTableBulkAction('categorize', $items, data: ['category_id' => $toys->id, 'remember' => true])
        ->assertNotified('Organizando '.$items->count().' productos en Juguetes');

    expect(Product::query()->count())->toBe(0);

    $job = null;
    Queue::assertPushedOn(CategorizeCatalogItemsJob::QUEUE, CategorizeCatalogItemsJob::class, function (CategorizeCatalogItemsJob $pushed) use (&$job) {
        $job = $pushed;

        return true;
    });

    // El trabajador de la cola no tiene sesión ni organización: el trabajo las fija él mismo.
    auth()->logout();
    app(CurrentOrganization::class)->forget();
    app()->call([$job, 'handle']);

    expect(Product::query()->withoutGlobalScopes()->where('category_id', $toys->id)->count())->toBe($items->count())
        ->and(CatalogSourceCategory::query()->withoutGlobalScopes()->where('external_name', 'JUGUETERIA')->sole()->category_id)->toBe($toys->id)
        ->and(auth()->check())->toBeFalse();
});

it('cambia la categoría de varios productos y los muestra en «Sin categoría»', function () {
    actingAsRole('admin');
    Filament::setCurrentPanel('admin');
    $category = Category::factory()->create();
    $products = Product::factory()->count(2)->create(['category_id' => null]);

    Livewire::test(ListProducts::class)
        ->set('activeTab', 'without_category')
        ->assertCanSeeTableRecords($products)
        ->callTableBulkAction('changeCategory', $products, data: ['category_id' => $category->id])
        ->assertNotified();

    expect(Product::query()->whereNull('category_id')->count())->toBe(0);
});

it('abre las páginas nuevas del catálogo y las oculta a quien no gestiona la sincronización', function () {
    $user = actingAsRole('purchasing');
    $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $user->save();
    CatalogChange::factory()->create();

    $this->get('/admin/novedades-catalogo')->assertOk()->assertSee('Sin revisar');
    $this->get('/admin/novedades-catalogo?tab=all')->assertOk();
    $this->get('/admin/sincronizacion')->assertOk()->assertSee('Sin categoría');

    $marketing = User::factory()->create(['organization_id' => $user->organization_id]);
    $marketing->assignRole('marketing');
    $marketing->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $marketing->save();

    $this->actingAs($marketing)->get('/admin/novedades-catalogo')->assertForbidden();
});

it('cada novedad explica qué significa y se marca revisada con un clic en su fila', function () {
    $user = actingAsRole('purchasing');
    $source = sourceImporting();
    app(CatalogSynchronizer::class)->sync($source, [external('A', 10_000)], user: $user);
    $item = CatalogSourceItem::query()->sole();

    expect(CatalogChangeType::Created->hint())->toContain('Elige su categoría');

    Livewire::test(ListCatalogSourceItems::class)
        ->set('activeTab', 'all')
        ->assertTableActionVisible('reviewChange', $item)
        ->callTableAction('reviewChange', $item)
        ->assertNotified('Novedad revisada');

    expect(CatalogChange::query()->whereNull('reviewed_at')->count())->toBe(0);

    Livewire::test(ListCatalogSourceItems::class)
        ->set('activeTab', 'all')
        ->assertTableActionHidden('reviewChange', $item->fresh());
});

it('la sincronización muestra el proveedor y deja elegir columnas (D-61)', function () {
    $user = actingAsRole('purchasing');
    $source = sourceImporting();
    app(CatalogSynchronizer::class)->sync($source, [external('A', 10_000)], user: $user);
    $item = CatalogSourceItem::query()->sole();

    Livewire::test(ListCatalogSourceItems::class)
        ->set('activeTab', 'all')
        ->assertTableColumnVisible('supplier')
        ->assertTableColumnStateSet('supplier', $source->supplier->name, $item)
        ->assertCanRenderTableColumn('supplier')
        ->assertTableColumnExists('external_id')
        ->assertCanNotRenderTableColumn('external_id');
});

it('el panel de filtros filtra por precio de venta, costo, categoría, novedad y estado (D-66)', function () {
    $user = actingAsRole('purchasing');
    $source = sourceImporting();
    app(CatalogSynchronizer::class)->sync($source, [external('A', 10_000), external('B', 50_000), external('C', 30_000, visible: false)], user: $user);
    $items = CatalogSourceItem::query()->get()->keyBy('external_id');
    $productA = $items['A']->product();
    $productA->defaultVariant->forceFill(['price' => 99_000])->save();
    $category = Category::factory()->create();
    $productA->forceFill(['category_id' => $category->id])->save();

    Livewire::test(ListCatalogSourceItems::class)
        ->set('activeTab', 'all')
        ->filterTable('unit_cost', ['from' => '$20.000', 'until' => ''])
        ->assertCanSeeTableRecords([$items['B'], $items['C']])
        ->assertCanNotSeeTableRecords([$items['A']])
        ->resetTableFilters()
        ->filterTable('sale_price', ['from' => '90000'])
        ->assertCanSeeTableRecords([$items['A']])
        ->assertCanNotSeeTableRecords([$items['B']])
        ->resetTableFilters()
        ->filterTable('icomez_category', [$category->id])
        ->assertCanSeeTableRecords([$items['A']])
        ->assertCanNotSeeTableRecords([$items['B']])
        ->resetTableFilters()
        ->filterTable('is_visible', false)
        ->assertCanSeeTableRecords([$items['C']])
        ->assertCanNotSeeTableRecords([$items['A'], $items['B']])
        ->resetTableFilters()
        ->filterTable('novelty', [CatalogChangeType::Created->value])
        ->assertCanSeeTableRecords([$items['A']]);
});

it('muestra el % de ganancia y filtra precio de venta y costo en cero (D-67)', function () {
    $user = actingAsRole('purchasing');
    $source = sourceImporting();
    app(CatalogSynchronizer::class)->sync($source, [external('A', 10_000), external('B', 20_000), external('D', 0)], user: $user);
    $items = CatalogSourceItem::query()->get()->keyBy('external_id');
    $productA = $items['A']->product();
    $productA->defaultVariant->forceFill(['price' => 99_000])->save();
    $productA->forceFill(['margin_percent' => '30'])->save();
    $items['B']->product()->defaultVariant->forceFill(['price' => 0])->save();
    $expected = rtrim(rtrim(ProductsTable::breakdown($productA->fresh())->analyze(99_000)['margin_percent'], '0'), '.').' %';

    Livewire::test(ListCatalogSourceItems::class)
        ->set('activeTab', 'all')
        ->assertCanRenderTableColumn('margin')
        ->assertTableColumnStateSet('margin', $expected, $items['A'])
        ->assertTableColumnStateSet('margin', null, $items['B'])
        ->filterTable('zero_price', true)
        ->assertCanSeeTableRecords([$items['B']])
        ->assertCanNotSeeTableRecords([$items['A']])
        ->resetTableFilters()
        ->filterTable('zero_cost', true)
        ->assertCanSeeTableRecords([$items['D']])
        ->assertCanNotSeeTableRecords([$items['A'], $items['B']]);
});

it('las tarjetas cuentan la última novedad pendiente, la misma que se ve en la fila (D-62)', function () {
    $user = actingAsRole('purchasing');
    $source = sourceImporting();
    $sync = app(CatalogSynchronizer::class);
    $sync->sync($source, [external('A', 10_000)], user: $user);
    CatalogChange::query()->update(['reviewed_at' => now()]);
    $sync->sync($source, [external('A', 8_000)]);
    $item = CatalogSourceItem::query()->sole();

    expect(CatalogSourceItem::query()->withPendingChange([CatalogChangeType::CostDown])->count())->toBe(1);

    // Llega una novedad más reciente de otro tipo: ya no cuenta como «Bajó el costo».
    CatalogChange::query()->create([
        'catalog_source_id' => $source->id, 'external_id' => 'A', 'external_name' => 'PRODUCTO A',
        'type' => CatalogChangeType::SupplierUpdate, 'product_id' => $item->product()?->id,
    ]);

    expect(CatalogSourceItem::query()->withPendingChange([CatalogChangeType::CostDown])->count())->toBe(0)
        ->and(CatalogSourceItem::query()->withPendingChange([CatalogChangeType::SupplierUpdate])->count())->toBe(1)
        ->and($item->fresh()->pendingChange()?->type)->toBe(CatalogChangeType::SupplierUpdate);
});

it('la pantalla de sincronización se actualiza sola, más seguido si trabaja en segundo plano (D-62)', function () {
    $user = actingAsRole('purchasing');

    Livewire::test(ListCatalogSourceItems::class)->assertSeeHtml('wire:poll.30s');

    CategorizeCatalogItemsJob::markRunning($user->organization_id);
    expect(CatalogSourceItemResource::isWorkingInBackground())->toBeTrue();
    Livewire::test(ListCatalogSourceItems::class)->assertSeeHtml('wire:poll.5s');
});
