<?php

use App\Domain\CatalogSync\CatalogSyncException;
use App\Domain\CatalogSync\ImportCatalogItems;
use App\Domain\CatalogSync\ReferencePriceProfit;
use App\Domain\CatalogSync\SyncCatalogSource;
use App\Domain\CatalogSync\SyncProgress;
use App\Domain\CatalogSync\TreintaClient;
use App\Enums\AvailabilityStatus;
use App\Enums\OrderStatus;
use App\Filament\Resources\CatalogSources\Pages\ListCatalogSources;
use App\Jobs\SyncCatalogSourceJob;
use App\Models\CatalogSource;
use App\Models\CatalogSourceCategory;
use App\Models\CatalogSourceItem;
use App\Models\Category;
use App\Models\ProductVariant;
use App\Models\SupplierConfirmation;
use App\Models\SupplierOffer;
use App\Support\SystemStatus;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

/** Página pública de Treinta con sus datos incrustados como los publica Next.js. */
function treintaPage(array $data): string
{
    $payload = '5:'.json_encode(['$', '$L1f', null, $data], JSON_UNESCAPED_UNICODE)."\n";

    return '<html><body><script>self.__next_f.push([1,'.json_encode($payload, JSON_UNESCAPED_UNICODE).'])</script></body></html>';
}

/**
 * Simula el catálogo «newbarber»: una categoría con un producto Mayorista/Detal. El stock
 * mayorista se lee de $GLOBALS['treintaStock'] para poder cambiarlo entre sincronizaciones.
 */
function fakeTreinta(int $wholesaleStock = 100): void
{
    $GLOBALS['treintaStock'] = $wholesaleStock;
    $GLOBALS['treintaRequests'] = [];

    $summary = ['id' => 'p-1', 'name' => '  Kit de tijeras X2  YX-12', 'description' => 'Tijeras profesionales', 'price' => [35000, 55000], 'category' => '$undefined', 'imageUrl' => 'https://cdn.treinta.co/web-app/inventory/s/a.jpeg', 'isVisible' => 1, 'stock' => 200, 'hasVariants' => true];
    $detail = [...$summary, 'category' => 'Tijeras', 'imageUrls' => ['https://cdn.treinta.co/web-app/inventory/s/a.jpeg', 'https://otro-sitio.com/b.jpeg'], 'stock' => null, 'variants' => [
        ['id' => 'v-1', 'name' => 'Detal', 'price' => '55000.00', 'stock' => 100, 'stockMin' => 5, 'status' => 'enabled', 'attributes' => [['name' => 'Tipos de venta', 'value' => 'Detal ']]],
        ['id' => 'v-2', 'name' => 'Mayorista', 'price' => '35000.00', 'stock' => 100, 'stockMin' => 5, 'status' => 'enabled', 'attributes' => [['name' => 'Tipos de venta', 'value' => 'Mayorista']]],
    ]];

    Http::fake(function (Request $request) use ($summary, $detail) {
        // Como en Treinta, la lista muestra la existencia total de las variantes.
        $summary['stock'] = 100 + $GLOBALS['treintaStock'];
        $GLOBALS['treintaRequests'][] = $request->url();

        if (str_contains($request->url(), '/newbarber/product/p-1')) {
            $detail['variants'][1]['stock'] = $GLOBALS['treintaStock'];

            return Http::response(treintaPage(['product' => $detail]));
        }

        return Http::response(treintaPage([
            'categories' => [['id' => 'c-1', 'name' => 'Tijeras']],
            'initialProducts' => [$summary],
            'hasNextPage' => false,
            'storeId' => 'tienda',
        ]));
    });
}

beforeEach(function () {
    Queue::fake();
    config(['icomez.treinta.pause_ms' => 0]);
});

it('acepta solo enlaces de catálogos de Treinta', function () {
    expect(TreintaClient::storeSlug('https://catalogo.treinta.co/newbarber'))->toBe('newbarber');

    expect(fn () => TreintaClient::storeSlug('https://vercatalogo.com/newbarber'))->toThrow(CatalogSyncException::class);
});

it('lee la ficha: Mayorista es el costo, Detal solo referencia, con stock, categoría y fotos de Treinta', function () {
    fakeTreinta();
    $source = new CatalogSource(['provider' => CatalogSource::PROVIDER_TREINTA, 'url' => 'https://catalogo.treinta.co/newbarber']);

    $products = app(TreintaClient::class)->fetch($source);

    expect($products)->toHaveCount(1);
    $product = $products[0];
    expect($product->unitCost)->toBe(35000)
        ->and($product->referencePrice)->toBe(55000)
        ->and($product->reportedQuantity)->toBe(100)
        ->and($product->category)->toBe('Tijeras')
        ->and($product->name)->toBe('Kit de tijeras X2 YX-12')
        ->and($product->imageUrls)->toBe(['https://cdn.treinta.co/web-app/inventory/s/a.jpeg'])
        ->and($product->packInfo)->toContain('Precio detal del proveedor: $55.000')
        ->and($product->isAvailable())->toBeTrue();
});

it('sincroniza New Barber como opción nueva: costo mayorista oculto, stock del proveedor y agotado en 0', function () {
    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create(['provider' => CatalogSource::PROVIDER_TREINTA, 'url' => 'https://catalogo.treinta.co/newbarber']);
    (new CatalogSourceCategory(['external_name' => 'Tijeras']))
        ->forceFill(['catalog_source_id' => $source->id, 'import_enabled' => true, 'category_id' => Category::factory()->create()->id])->save();

    fakeTreinta();
    $result = app(SyncCatalogSource::class)->fromRemote($source, $user);

    $offer = SupplierOffer::query()->where('supplier_reference', 'p-1')->firstOrFail();
    expect($result->created)->toBe(1)
        ->and($offer->cost)->toBe(35000)
        ->and($offer->reported_quantity)->toBe(100)
        ->and($offer->reference_price)->toBe(55000)
        ->and($offer->availability_status)->toBe(AvailabilityStatus::ReportedAvailable)
        ->and($offer->variant->price)->toBeNull()
        ->and($offer->variant->product->description)->toBe('Tijeras profesionales');

    // El proveedor publica stock 0: queda agotado. Lo que no aparece no se marca (lectura parcial).
    $GLOBALS['treintaStock'] = 0;
    app(SyncCatalogSource::class)->fromRemote($source, $user);

    expect($offer->fresh()->availability_status)->toBe(AvailabilityStatus::OutOfStock)
        ->and($offer->fresh()->reported_quantity)->toBe(0);
});

it('muestra el avance de la sincronización en curso y lo borra al terminar', function () {
    expect(SyncProgress::label(['phase' => SyncProgress::DETAILS, 'done' => 200, 'total' => 400, 'queued_at' => now()->getTimestamp()]))
        ->toBe('En curso · 62 % · leyendo fichas 200 de 400')
        ->and(SyncProgress::label(['phase' => SyncProgress::QUEUED, 'queued_at' => now()->subMinutes(5)->getTimestamp()]))
        ->toContain('la cola de trabajos no está corriendo');

    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create(['provider' => CatalogSource::PROVIDER_TREINTA, 'url' => 'https://catalogo.treinta.co/newbarber']);

    SyncProgress::put($source->id, ['phase' => SyncProgress::DETAILS, 'done' => 50, 'total' => 100]);
    Livewire::test(ListCatalogSources::class)->assertSee('En curso')->assertSee('leyendo fichas 50 de 100');

    fakeTreinta();
    app(SyncCatalogSource::class)->fromRemote($source, $user);

    expect(SyncProgress::get($source->id))->toBeNull();
});

it('al importar desde «Sin categoría» llegan el stock, el precio detal y la descripción', function () {
    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create(['provider' => CatalogSource::PROVIDER_TREINTA, 'url' => 'https://catalogo.treinta.co/newbarber']);

    fakeTreinta();
    app(SyncCatalogSource::class)->fromRemote($source, $user);

    $item = CatalogSourceItem::query()->where('external_id', 'p-1')->firstOrFail();
    expect($item->reported_quantity)->toBe(100)->and($item->reference_price)->toBe(55000);

    app(ImportCatalogItems::class)->handle([$item], Category::factory()->create(), $user);

    $offer = SupplierOffer::query()->where('supplier_reference', 'p-1')->firstOrFail();
    expect($offer->reported_quantity)->toBe(100)
        ->and($offer->reference_price)->toBe(55000)
        ->and($offer->variant->product->description)->toBe('Tijeras profesionales');
});

it('con la opción del catálogo, la ganancia es Detal − Mayorista y se suma la mensajería', function () {
    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create([
        'provider' => CatalogSource::PROVIDER_TREINTA, 'url' => 'https://catalogo.treinta.co/newbarber',
        'use_reference_price' => true, 'shipping_per_unit' => 8_000,
    ]);
    (new CatalogSourceCategory(['external_name' => 'Tijeras']))
        ->forceFill(['catalog_source_id' => $source->id, 'import_enabled' => true, 'category_id' => Category::factory()->create()->id])->save();

    fakeTreinta();
    app(SyncCatalogSource::class)->fromRemote($source, $user);

    $product = SupplierOffer::query()->where('supplier_reference', 'p-1')->firstOrFail()->variant->product;
    expect($product->margin_amount)->toBe(20_000)
        ->and($product->shipping_included)->toBe(8_000);

    // Si alguien cambia la ganancia a mano, la sincronización la respeta; «Aplicar» la reemplaza.
    $product->forceFill(['margin_amount' => 30_000])->save();
    app(SyncCatalogSource::class)->fromRemote($source, $user);
    expect($product->fresh()->margin_amount)->toBe(30_000);

    expect(app(ReferencePriceProfit::class)->applyToSource($source))->toBe(1)
        ->and($product->fresh()->margin_amount)->toBe(20_000);
});

it('sin la opción (como Viral Tech) no se toca la ganancia ni la mensajería', function () {
    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create(['provider' => CatalogSource::PROVIDER_TREINTA, 'url' => 'https://catalogo.treinta.co/newbarber']);
    (new CatalogSourceCategory(['external_name' => 'Tijeras']))
        ->forceFill(['catalog_source_id' => $source->id, 'import_enabled' => true, 'category_id' => Category::factory()->create()->id])->save();

    fakeTreinta();
    app(SyncCatalogSource::class)->fromRemote($source, $user);

    $product = SupplierOffer::query()->where('supplier_reference', 'p-1')->firstOrFail()->variant->product;
    expect($product->margin_amount)->toBeNull()->and($product->shipping_included)->toBeNull();
});

/** Cuántas veces se abrió la ficha del producto en el catálogo simulado. */
function treintaDetailReads(): int
{
    return count(array_filter($GLOBALS['treintaRequests'], fn (string $url) => str_contains($url, '/product/p-1')));
}

it('lectura rápida: si la lista no cambió no abre la ficha; si cambia la existencia sí, y cada día lee todo', function () {
    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create(['provider' => CatalogSource::PROVIDER_TREINTA, 'url' => 'https://catalogo.treinta.co/newbarber']);
    fakeTreinta();

    app(SyncCatalogSource::class)->fromRemote($source, $user);
    expect(treintaDetailReads())->toBe(1)
        ->and($source->fresh()->last_full_read_at)->not->toBeNull()
        ->and(CatalogSourceItem::query()->sole()->fingerprint)->not->toBeNull();

    // Sin cambios: no abre la ficha y conserva los datos.
    $GLOBALS['treintaRequests'] = [];
    app(SyncCatalogSource::class)->fromRemote($source->fresh(), $user);
    expect(treintaDetailReads())->toBe(0)
        ->and(CatalogSourceItem::query()->sole()->unit_cost)->toBe(35000)
        ->and(CatalogSourceItem::query()->sole()->reported_quantity)->toBe(100);

    // Cambia la existencia: la lista lo muestra y se abre la ficha.
    $GLOBALS['treintaStock'] = 7;
    app(SyncCatalogSource::class)->fromRemote($source->fresh(), $user);
    expect(treintaDetailReads())->toBe(1)
        ->and(CatalogSourceItem::query()->sole()->reported_quantity)->toBe(7);

    // Pasó un día: lectura completa aunque no haya cambios.
    $GLOBALS['treintaRequests'] = [];
    $source->forceFill(['last_full_read_at' => now()->subHours(25)])->save();
    app(SyncCatalogSource::class)->fromRemote($source->fresh(), $user);
    expect(treintaDetailReads())->toBe(1);
});

it('la sincronización va en su propia fila y una sincronización en curso no se toma como cola detenida', function () {
    expect((new SyncCatalogSourceJob(1))->queue)->toBe('sync');

    config(['queue.default' => 'database']);
    DB::table('jobs')->insert([
        'queue' => 'sync', 'payload' => '{}', 'attempts' => 1,
        'reserved_at' => now()->getTimestamp(), 'available_at' => now()->subHour()->getTimestamp(), 'created_at' => now()->subHour()->getTimestamp(),
    ]);
    expect(app(SystemStatus::class)->queueLooksStalled())->toBeFalse();

    DB::table('jobs')->insert([
        'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
        'reserved_at' => null, 'available_at' => now()->subHour()->getTimestamp(), 'created_at' => now()->subHour()->getTimestamp(),
    ]);
    // En la nube un solo procesador atiende las dos filas: mientras sincroniza, las fotos esperan su turno.
    expect(app(SystemStatus::class)->queueLooksStalled())->toBeFalse();

    // Sin nada en curso ni señal de vida, las tareas viejas sí indican una cola detenida.
    DB::table('jobs')->where('queue', 'sync')->delete();
    expect(app(SystemStatus::class)->queueLooksStalled())->toBeTrue();
});

it('al entrar un pedido de un proveedor «se confirma solo», revisa en vivo la ficha del producto pedido', function () {
    storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();

    $link = function (int $stock): ProductVariant {
        $variant = sellableVariant();
        $offer = $variant->preferredOffer;
        $source = CatalogSource::factory()->create(['supplier_id' => $offer->supplier_id, 'provider' => CatalogSource::PROVIDER_TREINTA, 'url' => 'https://catalogo.treinta.co/newbarber']);
        $offer->forceFill(['catalog_source_id' => $source->id, 'availability_status' => AvailabilityStatus::ReportedAvailable, 'reported_quantity' => 50])->save();
        $offer->supplier->forceFill(['stock_confirmation_mode' => 'catalog'])->save();
        (new CatalogSourceItem)->forceFill([
            'organization_id' => $source->organization_id, 'catalog_source_id' => $source->id, 'external_id' => 'p-1', 'name' => 'Kit',
            'external_category' => 'Tijeras', 'unit_cost' => 35000, 'supplier_offer_id' => $offer->id, 'first_seen_at' => now(), 'last_seen_at' => now(),
        ])->save();
        fakeTreinta($stock);

        return $variant;
    };

    // Su catálogo guardado dice 50, pero en vivo ya no hay: se le pregunta.
    $asked = placeOrder([$link(0)->id => 1]);
    expect($asked->fresh()->status)->toBe(OrderStatus::Pending)
        ->and(treintaDetailReads())->toBe(1);

    $auto = placeOrder([$link(10)->id => 2], phone: '573005556677');
    expect($auto->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and(SupplierConfirmation::query()->where('order_id', $auto->id)->sole()->responded_via)->toBe('catalog');
});
