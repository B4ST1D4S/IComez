<?php

use App\Domain\Catalog\Actions\PublishWithSuggestedPrice;
use App\Domain\CatalogSync\CatalogSyncException;
use App\Domain\CatalogSync\ProductNameFormatter;
use App\Domain\CatalogSync\SyncCatalogSource;
use App\Domain\CatalogSync\VercatalogoParser;
use App\Enums\AvailabilityStatus;
use App\Enums\ProductStatus;
use App\Jobs\DownloadCatalogImages;
use App\Models\CatalogSource;
use App\Models\CatalogSourceCategory;
use App\Models\Category;
use App\Models\OfferCostChange;
use App\Models\Product;
use App\Models\SupplierOffer;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/** @return list<array<string, mixed>> */
function viraltechSample(): array
{
    return json_decode((string) file_get_contents(base_path('tests/Fixtures/vercatalogo-viraltech.json')), true);
}

function enableCategory(CatalogSource $source, string $external, ?Category $category = null): void
{
    $mapping = CatalogSourceCategory::query()->where('catalog_source_id', $source->id)->where('external_name', $external)->first()
        ?? new CatalogSourceCategory(['external_name' => $external]);
    $mapping->forceFill(['catalog_source_id' => $source->id, 'import_enabled' => true, 'category_id' => $category?->id])->save();
}

beforeEach(fn () => Queue::fake());

it('lee la muestra real de ViralTech: referencia, nombre, costo sin IVA, paca y fotos', function () {
    $products = app(VercatalogoParser::class)->parse(viraltechSample());
    $fairy = collect($products)->first(fn ($p) => str_contains($p->name, 'HADA VOLADORA 802'));

    expect($products)->toHaveCount(50)
        ->and($fairy->unitCost)->toBe(13000)
        ->and($fairy->packInfo)->toBe('PACA X 120 UND')
        ->and($fairy->category)->toBe('JUGUETERIA')
        ->and($fairy->imageUrls)->not->toBeEmpty()
        ->and(collect($products)->pluck('category')->unique())->toContain(CatalogSourceCategory::UNCATEGORIZED);
});

it('la primera sincronización registra las categorías y solo importa las elegidas', function () {
    $user = actingAsRole('purchasing');
    $toys = Category::factory()->create(['name' => 'Juguetes', 'slug' => 'juguetes']);
    $source = CatalogSource::factory()->create();

    $first = app(SyncCatalogSource::class)->fromJson($source, json_encode(viraltechSample()), $user);

    expect($first->created)->toBe(0)
        ->and($first->skippedCategories)->toBe(50)
        ->and($source->categoryMappings()->where('external_name', 'JUGUETERIA')->value('category_id'))->toBe($toys->id);

    $source->categoryMappings()->where('external_name', 'JUGUETERIA')->update(['import_enabled' => true]);
    $second = app(SyncCatalogSource::class)->fromJson($source, json_encode(viraltechSample()), $user);

    $fairy = Product::query()->where('name', 'Hada Voladora 802')->sole();
    $offer = $fairy->defaultVariant->offers()->sole();

    expect($second->created)->toBe(29)
        ->and($fairy->status)->toBe(ProductStatus::Imported)
        ->and($fairy->category_id)->toBe($toys->id)
        ->and($fairy->defaultVariant->price)->toBeNull()
        ->and($offer->cost)->toBe(13000)
        ->and($offer->cost_tax_rate)->toBe('19.00')
        ->and($offer->notes)->toBe('PACA X 120 UND')
        ->and($offer->catalog_source_id)->toBe($source->id);

    Queue::assertPushed(DownloadCatalogImages::class, 29);
});

it('al resincronizar actualiza costo y disponibilidad sin tocar lo que editó IComez', function () {
    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create();
    enableCategory($source, 'JUGUETERIA');
    app(SyncCatalogSource::class)->fromJson($source, json_encode(viraltechSample()), $user);

    $product = Product::query()->where('name', 'Hada Voladora 802')->sole();
    $product->update(['name' => 'Hada voladora con luces', 'description' => 'Mi descripción']);

    $records = array_map(function (array $record) {
        if (str_contains($record['desccli'], 'HADA VOLADORA 802')) {
            $record['pcia'] = 14500;
        }

        return $record;
    }, viraltechSample());

    $result = app(SyncCatalogSource::class)->fromJson($source, json_encode($records), $user);
    $product->refresh();

    expect($result->created)->toBe(0)
        ->and($result->costChanged)->toBe(1)
        ->and($product->name)->toBe('Hada voladora con luces')
        ->and($product->description)->toBe('Mi descripción')
        ->and($product->defaultVariant->offers()->sole()->cost)->toBe(14500)
        ->and(OfferCostChange::query()->where('source', 'sync')->where('new_cost', 14500)->exists())->toBeTrue();
});

it('marca agotado lo que desaparece del catálogo completo y protege ante respuestas incompletas', function () {
    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create();
    enableCategory($source, 'JUGUETERIA');
    $sample = viraltechSample();
    app(SyncCatalogSource::class)->fromJson($source, json_encode($sample), $user, isComplete: true);

    $withoutFlashlight = array_values(array_filter($sample, fn ($r) => ! str_contains($r['desccli'], 'HADA VOLADORA 802')));
    $result = app(SyncCatalogSource::class)->fromJson($source, json_encode($withoutFlashlight), $user, isComplete: true);

    $offer = SupplierOffer::query()->where('supplier_product_name', 'like', 'HADA VOLADORA 802%')->sole();
    expect($result->markedOutOfStock)->toBe(1)
        ->and($offer->availability_status)->toBe(AvailabilityStatus::OutOfStock);

    $tiny = app(SyncCatalogSource::class)->fromJson($source, json_encode(array_slice($sample, 0, 3)), $user, isComplete: true);

    expect($tiny->markedOutOfStock)->toBe(0)
        ->and($tiny->warnings)->not->toBeEmpty()
        ->and($source->fresh()->last_status)->toBe('warning');
});

it('no sincroniza sin autorización registrada ni con roles sin permiso', function () {
    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create();
    $source->supplier->update(['catalog_access_authorized_at' => null]);

    expect(fn () => app(SyncCatalogSource::class)->fromJson($source->fresh(), '[]', $user))
        ->toThrow(CatalogSyncException::class, 'autorización');

    $sales = actingAsRole('sales');
    expect(fn () => app(SyncCatalogSource::class)->fromJson($source, '[]', $sales))
        ->toThrow(CatalogSyncException::class, 'permiso');
});

it('lee el catálogo en línea paginando con la sesión pública de la página', function () {
    actingAsRole('purchasing');
    $source = CatalogSource::factory()->create(['url' => 'https://vercatalogo.com/catalogoviraltechsas01']);
    enableCategory($source, 'JUGUETERIA');
    $page = '<html><script id="initial-catalog-data" type="application/json">{"settings":{"settings":{"app_name":"viraltechsas","storage_id":"GEN"}},"session":{"token":"tok123","expires_in":900}}</script></html>';

    Http::fake([
        'api-latam.vercatalogo.com/catalogoviraltechsas01/product/search*' => Http::sequence()
            ->push(viraltechSample())
            ->push([]),
        'https://vercatalogo.com/*' => Http::response($page),
    ]);

    $result = app(SyncCatalogSource::class)->fromRemote($source);

    expect($result->received)->toBe(50)->and($result->created)->toBe(29);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'product/search') && $request->header('X-VC-Token')[0] === 'tok123');
});

it('registra la falla si el catálogo en línea no responde', function () {
    actingAsRole('purchasing');
    $source = CatalogSource::factory()->create(['url' => 'https://vercatalogo.com/catalogoviraltechsas01']);
    Http::fake(['*' => Http::response('caído', 503)]);

    expect(fn () => app(SyncCatalogSource::class)->fromRemote($source))->toThrow(CatalogSyncException::class);
    expect($source->fresh()->last_status)->toBe('failed');
});

it('descarga copias de las fotos solo desde el almacenamiento del catálogo', function () {
    actingAsRole('purchasing');
    Storage::fake('public');
    $product = Product::factory()->create();
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    Http::fake(['*.digitaloceanspaces.com/*' => Http::response($png, 200, ['Content-Type' => 'image/png'])]);

    (new DownloadCatalogImages($product->id, [
        'https://vercatalogo101.nyc3.digitaloceanspaces.com/images/a.png',
        'https://sitio-malicioso.example/b.png',
    ]))->handle();

    $images = $product->images()->get();
    expect($images)->toHaveCount(1);
    Storage::disk('public')->assertExists($images->first()->path);
});

it('publica productos importados con el precio sugerido', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => true]);
    $source = CatalogSource::factory()->create();
    enableCategory($source, 'JUGUETERIA', Category::factory()->withMargin(30)->create(['tax_rate' => '19']));
    app(SyncCatalogSource::class)->fromJson($source, json_encode(viraltechSample()), $user);

    $product = Product::query()->where('name', 'Hada Voladora 802')->sole();
    app(PublishWithSuggestedPrice::class)->handle($product, $user);
    $product->refresh();

    expect($product->status)->toBe(ProductStatus::Published)
        ->and($product->defaultVariant->price)->toBeGreaterThan(13000 * 119 / 100);
});

it('formatea nombres en mayúsculas conservando referencias y siglas', function (string $input, string $expected) {
    expect(ProductNameFormatter::format($input))->toBe($expected);
})->with([
    ['MINI PARLANTE WS-887', 'Mini Parlante WS-887'],
    ['ARBUSTO DECORATIVO CON LUCES LED A2406', 'Arbusto Decorativo con Luces LED A2406'],
    ['ANTENA TDT DVB-YY555', 'Antena TDT DVB-YY555'],
    ['MUÑECA V-1874', 'Muñeca V-1874'],
]);
