<?php

use App\Domain\CatalogSync\CatalogSyncException;
use App\Domain\CatalogSync\SupplierPrices;
use App\Domain\CatalogSync\SyncCatalogSource;
use App\Domain\CatalogSync\VercatalogoParser;
use App\Domain\Pricing\VariantPricing;
use App\Enums\AvailabilityStatus;
use App\Enums\CatalogChangeType;
use App\Filament\Resources\CatalogChanges\Pages\ListCatalogChanges;
use App\Filament\Resources\CatalogSources\Pages\ListCatalogSources;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Suppliers\Pages\EditSupplier;
use App\Filament\Resources\Suppliers\Pages\SupplierPriceResponses;
use App\Jobs\SyncCatalogSourceJob;
use App\Livewire\Supplier\PriceSheet;
use App\Models\CatalogChange;
use App\Models\CatalogSource;
use App\Models\CatalogSourceCategory;
use App\Models\Category;
use App\Models\OfferCostChange;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use App\Models\SupplierPriceLink;
use App\Models\User;
use App\Notifications\SupplierPriceRequest;
use App\Support\CurrentOrganization;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(fn () => Queue::fake());

/**
 * Catálogo como el de Variedades Castaño: sin precios y con la referencia en «etiqueta».
 *
 * @return list<array<string, mixed>>
 */
function castanoSample(): array
{
    return [
        ['idref' => 'cast001', 'desccli' => 'COLA DE CABALLO PREMIUM', 'pcia' => 0, 'psia' => 0, 'precioreg' => 0, 'etiqueta' => 'VC-1020',
            'mostrar_precio' => 0, 'web' => 1, 'categorias' => 'ACCESORIOS', 'custom' => '{"images":[]}'],
        ['idref' => 'cast002', 'desccli' => 'PEINETA DECORADA', 'pcia' => 0, 'psia' => 0, 'precioreg' => 0, 'etiqueta' => 'CONTADO',
            'mostrar_precio' => 0, 'web' => 1, 'categorias' => 'ACCESORIOS', 'custom' => '{"images":[]}'],
    ];
}

/** Oferta pendiente de costo de un proveedor. */
function pendingOffer(Supplier $supplier, array $attributes = []): SupplierOffer
{
    return SupplierOffer::factory()->create(array_merge(['supplier_id' => $supplier->id, 'cost' => 0, 'cost_pending' => true], $attributes));
}

it('importa sin precio cuando el catálogo lo permite y toma la referencia de la etiqueta', function () {
    $parser = app(VercatalogoParser::class);

    expect($parser->parse(castanoSample()))->toBeEmpty();

    $products = $parser->parse(castanoSample(), 'pcia', allowMissingPrice: true);

    expect($products)->toHaveCount(2)
        ->and($products[0]->hasCost())->toBeFalse()
        ->and($products[0]->reference)->toBe('VC-1020')
        ->and($products[1]->reference)->toBeNull();
});

it('un catálogo sin precios no se sincroniza como vacío: avisa que active importar sin costo', function () {
    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create(['import_without_cost' => false]);

    expect(fn () => app(SyncCatalogSource::class)->fromJson($source, json_encode(castanoSample()), $user))
        ->toThrow(CatalogSyncException::class, 'Importar aunque no tenga precio');
});

it('«Sincronizar ahora» de vercatalogo corre en segundo plano para no cortarse con catálogos grandes', function () {
    actingAsRole('admin');
    $source = CatalogSource::factory()->create();

    Livewire::test(ListCatalogSources::class)->callTableAction('syncNow', $source);

    Queue::assertPushed(SyncCatalogSourceJob::class, fn (SyncCatalogSourceJob $job) => $job->catalogSourceId === $source->id);
});

it('la sincronización deja el costo pendiente y no pisa lo que registró el proveedor', function () {
    $user = actingAsRole('purchasing');
    $source = CatalogSource::factory()->create(['import_without_cost' => true]);
    (new CatalogSourceCategory(['external_name' => 'ACCESORIOS']))->forceFill(['catalog_source_id' => $source->id, 'import_enabled' => true])->save();

    app(SyncCatalogSource::class)->fromJson($source, json_encode(castanoSample()), $user);

    $product = Product::query()->where('reference', 'VC-1020')->sole();
    $offer = $product->defaultVariant->offers()->sole();

    expect($offer->cost_pending)->toBeTrue()
        ->and(app(VariantPricing::class)->missingRequirements($product->defaultVariant))->toContain(
            'El proveedor aún no ha registrado el costo (pídeselo desde su ficha: «Pedir costos al proveedor»).'
        );

    app(SupplierPrices::class)->record($source->supplier, [$offer->id => ['cost' => '12.000', 'suggested_price' => '25000', 'available' => false, 'quantity' => '']]);
    app(SyncCatalogSource::class)->fromJson($source, json_encode(castanoSample()), $user);
    $offer->refresh();

    expect($offer->cost)->toBe(12000)
        ->and($offer->cost_pending)->toBeFalse()
        ->and($offer->reference_price)->toBe(25000)
        ->and($offer->supplier_available)->toBeFalse()
        ->and($offer->availability_status)->toBe(AvailabilityStatus::OutOfStock);
});

it('el proveedor solo cambia sus ofertas, se valida cada fila y queda la novedad para revisar', function () {
    actingAsRole('purchasing');
    $supplier = Supplier::factory()->create();
    $source = CatalogSource::factory()->create(['supplier_id' => $supplier->id]);
    $mine = pendingOffer($supplier, ['catalog_source_id' => $source->id]);
    $untouched = SupplierOffer::factory()->create(['supplier_id' => $supplier->id, 'cost' => 5000]);
    $invalid = pendingOffer($supplier);
    $foreign = SupplierOffer::factory()->create(['cost' => 7000]);
    $link = SupplierPriceLink::factory()->create(['supplier_id' => $supplier->id]);

    $result = app(SupplierPrices::class)->record($supplier, [
        $mine->id => ['cost' => '$8.500', 'suggested_price' => '15000', 'available' => true, 'quantity' => '40'],
        $untouched->id => ['cost' => '5000', 'suggested_price' => '', 'available' => true, 'quantity' => ''],
        $invalid->id => ['cost' => '9000', 'suggested_price' => '4000', 'available' => true, 'quantity' => ''],
        $foreign->id => ['cost' => '1', 'suggested_price' => '', 'available' => true, 'quantity' => ''],
    ], link: $link);

    expect($result['saved'])->toBe(1)
        ->and($result['errors'])->toHaveCount(1)
        ->and($result['errors'][0])->toContain('no puede ser menor que tu costo')
        ->and($mine->fresh()->cost)->toBe(8500)
        ->and($mine->fresh()->reported_quantity)->toBe(40)
        ->and($mine->fresh()->supplier_updated_at)->not->toBeNull()
        ->and($untouched->fresh()->supplier_updated_at)->toBeNull()
        ->and($invalid->fresh()->cost_pending)->toBeTrue()
        ->and($foreign->fresh()->cost)->toBe(7000)
        ->and($link->fresh()->saved_count)->toBe(1)
        ->and(OfferCostChange::query()->where('supplier_offer_id', $mine->id)->where('new_cost', 8500)->value('source'))->toBe('supplier')
        ->and(CatalogChange::query()->where('supplier_offer_id', $mine->id)->value('type'))->toBe(CatalogChangeType::SupplierUpdate);
});

it('el proveedor guarda desde el enlace secreto sin cuenta', function () {
    actingAsRole('purchasing');
    $supplier = Supplier::factory()->create();
    $offer = pendingOffer($supplier);
    $link = SupplierPriceLink::factory()->create(['supplier_id' => $supplier->id]);
    auth()->logout();

    $this->get(route('supplier.prices', $link->token))->assertOk()->assertSee($supplier->name);

    Livewire::test(PriceSheet::class, ['token' => $link->token])
        ->set("rows.{$offer->id}.cost", '10000')
        ->call('save')
        ->assertSee('Guardamos 1 producto.');

    expect($offer->fresh()->cost)->toBe(10000);
});

it('el enlace vencido no deja guardar y uno inventado no existe', function () {
    actingAsRole('purchasing');
    $link = SupplierPriceLink::factory()->expired()->create();
    auth()->logout();

    $this->get(route('supplier.prices', $link->token))->assertOk()->assertSee('venció');
    $this->get(route('supplier.prices', str_repeat('a', 64)))->assertNotFound();

    Livewire::test(PriceSheet::class, ['token' => $link->token])->call('save')->assertForbidden();
});

it('el proveedor con usuario entra a su hoja desde el portal y otros roles no', function () {
    actingAsRole('purchasing');
    $supplier = Supplier::factory()->create();
    pendingOffer($supplier);
    $portal = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->id(), 'supplier_id' => $supplier->id]);
    $portal->assignRole('supplier');
    $customer = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->id()]);
    $customer->assignRole('customer');

    $this->actingAs($portal)->get(route('store.supplier-portal.prices'))->assertOk()->assertSee('sin precio');
    $this->actingAs($customer)->get(route('store.supplier-portal.prices'))->assertRedirect();
});

it('el proveedor descarga el Excel, lo llena y lo sube', function () {
    actingAsRole('purchasing');
    $supplier = Supplier::factory()->create();
    $offer = pendingOffer($supplier);
    $link = SupplierPriceLink::factory()->create(['supplier_id' => $supplier->id]);
    auth()->logout();

    Livewire::test(PriceSheet::class, ['token' => $link->token])->call('download')->assertFileDownloaded();

    $csv = implode(',', SupplierPrices::COLUMNS)."\n{$offer->code},Producto,,Juguetes,\"11.500\",20000,Sí,12\n";
    $file = UploadedFile::fake()->createWithContent('precios.csv', $csv);

    Livewire::test(PriceSheet::class, ['token' => $link->token])
        ->set('sheetFile', $file)
        ->assertSee('Del archivo guardamos 1 producto.');

    expect($offer->fresh()->cost)->toBe(11500)
        ->and($offer->fresh()->reported_quantity)->toBe(12);
});

it('«Pedir costos al proveedor» crea el enlace y lo envía por correo', function () {
    Notification::fake();
    actingAsRole('purchasing');
    $supplier = Supplier::factory()->create();
    $supplier->contacts()->create(['name' => 'Ventas', 'email' => 'ventas@castano.test', 'is_primary' => true]);

    Livewire::test(EditSupplier::class, ['record' => $supplier->getRouteKey()])
        ->callAction('requestSupplierPrices', ['send_email' => true])
        ->assertNotified();

    $link = SupplierPriceLink::query()->where('supplier_id', $supplier->id)->sole();

    expect($link->expires_at->isFuture())->toBeTrue();
    Notification::assertSentOnDemand(SupplierPriceRequest::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'ventas@castano.test');
});

it('los roles sin permiso no pueden pedir costos al proveedor', function () {
    $user = actingAsRole('sales');
    $supplier = Supplier::factory()->create();

    expect(fn () => app(SupplierPrices::class)->createLink($supplier, $user))->toThrow(Exception::class, 'permiso');
});

it('la pestaña «Costo pendiente» lista solo productos sin costo de ningún proveedor', function () {
    actingAsRole('admin');
    $supplier = Supplier::factory()->create();
    $pending = pendingOffer($supplier);
    $covered = pendingOffer($supplier);
    SupplierOffer::factory()->create(['product_variant_id' => $covered->product_variant_id, 'cost' => 3000]);

    Livewire::test(ListProducts::class, ['activeTab' => 'cost_pending'])
        ->assertCanSeeTableRecords([$pending->variant->product])
        ->assertCanNotSeeTableRecords([$covered->variant->product]);
});

it('la hoja muestra la referencia y la categoría del producto', function () {
    actingAsRole('purchasing');
    $supplier = Supplier::factory()->create();
    $offer = pendingOffer($supplier);
    $category = Category::factory()->create(['name' => 'Juguetes de temporada']);
    $offer->variant->product->update(['reference' => 'VC-1020', 'category_id' => $category->id]);
    $link = SupplierPriceLink::factory()->create(['supplier_id' => $supplier->id]);
    auth()->logout();

    $this->get(route('supplier.prices', $link->token))->assertOk()->assertSee('VC-1020')->assertSee('Juguetes de temporada');

    $row = iterator_to_array(app(SupplierPrices::class)->sheetRows($supplier))[0];

    expect(SupplierPrices::COLUMNS)->toContain('Referencia', 'Categoría')
        ->and($row[2])->toBe('VC-1020')
        ->and($row[3])->toBe('Juguetes de temporada');
});

it('desde Productos se pide costo solo de los productos elegidos y el proveedor solo ve esos', function () {
    actingAsRole('admin');
    $supplier = Supplier::factory()->create();
    $chosen = pendingOffer($supplier);
    $notChosen = pendingOffer($supplier);
    $foreign = pendingOffer(Supplier::factory()->create());

    Livewire::test(ListProducts::class)
        ->callTableBulkAction('requestSupplierPrices', [$chosen->variant->product, $foreign->variant->product], ['supplier_id' => $supplier->id, 'send_email' => false])
        ->assertNotified();

    $link = SupplierPriceLink::query()->where('supplier_id', $supplier->id)->sole();
    expect($link->offer_ids)->toBe([$chosen->id]);

    auth()->logout();
    $this->get(route('supplier.prices', $link->token))->assertOk()
        ->assertSee($chosen->variant->product->name)
        ->assertDontSee($notChosen->variant->product->name);

    $result = app(SupplierPrices::class)->record($supplier, [
        $chosen->id => ['cost' => '9000'],
        $notChosen->id => ['cost' => '9000'],
    ], link: $link);

    expect($result['saved'])->toBe(1)
        ->and($notChosen->fresh()->cost_pending)->toBeTrue();
});

it('el filtro «Costo pendiente» junto con «Proveedor» deja lo que falta pedirle', function () {
    actingAsRole('admin');
    $supplier = Supplier::factory()->create();
    $pending = pendingOffer($supplier);
    $priced = SupplierOffer::factory()->create(['supplier_id' => $supplier->id, 'cost' => 4000]);
    $other = pendingOffer(Supplier::factory()->create());

    Livewire::test(ListProducts::class)
        ->filterTable('supplier', $supplier->id)
        ->filterTable('cost_pending')
        ->assertCanSeeTableRecords([$pending->variant->product])
        ->assertCanNotSeeTableRecords([$priced->variant->product, $other->variant->product]);
});

it('cuando el proveedor guarda, quien maneja los catálogos recibe el aviso en la campana', function () {
    $purchasing = actingAsRole('purchasing');
    $sales = User::factory()->create(['organization_id' => $purchasing->organization_id]);
    $sales->assignRole('sales');
    $supplier = Supplier::factory()->create();
    $source = CatalogSource::factory()->create(['supplier_id' => $supplier->id]);
    $offers = [pendingOffer($supplier, ['catalog_source_id' => $source->id]), pendingOffer($supplier, ['catalog_source_id' => $source->id])];

    app(SupplierPrices::class)->record($supplier, [
        $offers[0]->id => ['cost' => '8000', 'suggested_price' => '', 'available' => true, 'quantity' => ''],
        $offers[1]->id => ['cost' => '9000', 'suggested_price' => '', 'available' => true, 'quantity' => ''],
    ]);
    app(SupplierPrices::class)->record($supplier, [$offers[0]->id => ['cost' => '', 'suggested_price' => '', 'available' => true, 'quantity' => '']]);

    expect($purchasing->notifications()->count())->toBe(1)
        ->and($purchasing->notifications()->first()->data['title'])->toBe("{$supplier->name} registró precios")
        ->and($purchasing->notifications()->first()->data['body'])->toContain('2 productos')
        ->and($sales->notifications()->count())->toBe(0);

    Livewire::test(ListCatalogChanges::class, ['activeTab' => 'supplier'])
        ->assertCanSeeTableRecords(CatalogChange::query()->where('type', CatalogChangeType::SupplierUpdate)->get());
});

it('con un enlace vigente no crea otro: suma la nueva solicitud como Prioridad 2 y la hoja la separa', function () {
    $user = actingAsRole('admin');
    $supplier = Supplier::factory()->create();
    $first = pendingOffer($supplier);
    $second = pendingOffer($supplier);
    $third = pendingOffer($supplier);
    $prices = app(SupplierPrices::class);

    $created = $prices->requestPrices($supplier, $user, [$first->id]);
    $added = $prices->requestPrices($supplier, $user, [$first->id, $second->id]);
    $again = $prices->requestPrices($supplier, $user, [$second->id]);

    expect($created['reused'])->toBeFalse()
        ->and($added)->toMatchArray(['reused' => true, 'added' => 1, 'priority' => 2])
        ->and($added['link']->id)->toBe($created['link']->id)
        ->and($again)->toMatchArray(['reused' => true, 'added' => 0, 'priority' => null])
        ->and(SupplierPriceLink::query()->where('supplier_id', $supplier->id)->count())->toBe(1);

    $link = $created['link']->fresh();
    expect($link->offer_ids)->toBe([$first->id, $second->id])
        ->and($link->priorities())->toBe([$first->id => 1, $second->id => 2])
        ->and($link->expires_at->equalTo($created['link']->expires_at))->toBeTrue()
        ->and($prices->message($link, 2, 1))->toContain('Prioridad 2')->toContain($link->publicUrl());

    auth()->logout();
    $this->get(route('supplier.prices', $link->token))->assertOk()
        ->assertSeeInOrder(['Prioridad 1', $first->variant->product->name, 'Prioridad 2', $second->variant->product->name])
        ->assertDontSee($third->variant->product->name);
});

it('cuando el enlace venció, la nueva solicitud crea un enlace nuevo', function () {
    $user = actingAsRole('admin');
    $supplier = Supplier::factory()->create();
    $offer = pendingOffer($supplier);
    $old = SupplierPriceLink::factory()->expired()->create(['supplier_id' => $supplier->id, 'offer_ids' => [$offer->id]]);

    $request = app(SupplierPrices::class)->requestPrices($supplier, $user, [$offer->id]);

    expect($request['reused'])->toBeFalse()
        ->and($request['link']->id)->not->toBe($old->id)
        ->and($request['link']->priorities())->toBe([]);
});

it('desde Productos la segunda solicitud avisa que se sumó al enlace vigente', function () {
    actingAsRole('admin');
    $supplier = Supplier::factory()->create();
    $first = pendingOffer($supplier);
    $second = pendingOffer($supplier);

    Livewire::test(ListProducts::class)
        ->callTableBulkAction('requestSupplierPrices', [$first->variant->product], ['supplier_id' => $supplier->id, 'send_email' => false])
        ->assertNotified('Enlace listo para '.$supplier->name);

    Livewire::test(ListProducts::class)
        ->callTableBulkAction('requestSupplierPrices', [$second->variant->product], ['supplier_id' => $supplier->id, 'send_email' => false])
        ->assertNotified('Se sumaron 1 productos como «Prioridad 2» al enlace vigente');

    expect(SupplierPriceLink::query()->where('supplier_id', $supplier->id)->count())->toBe(1);
});

it('la hoja del proveedor siempre abre en «Sin precio» y «Todos» queda a un toque', function () {
    actingAsRole('admin');
    $supplier = Supplier::factory()->create();
    $priced = pendingOffer($supplier);
    $priced->forceFill(['cost' => 50_000, 'cost_pending' => false])->save();
    $link = SupplierPriceLink::factory()->create(['supplier_id' => $supplier->id]);
    auth()->logout();

    Livewire::test(PriceSheet::class, ['token' => $link->token])
        ->assertSet('onlyPending', true)
        ->assertSee('No tienes productos sin precio')
        ->set('onlyPending', false)
        ->assertSee($priced->variant->product->name);
});

it('reiniciar las pruebas de un proveedor borra sus enlaces y costos registrados y no toca a otros', function () {
    $user = actingAsRole('admin');
    $supplier = Supplier::factory()->create(['name' => 'Variedades Castaño']);
    $other = Supplier::factory()->create();
    $offer = pendingOffer($supplier);
    $otherOffer = pendingOffer($other);
    $prices = app(SupplierPrices::class);
    $link = $prices->createLink($supplier, $user, [$offer->id]);
    $prices->record($supplier, [$offer->id => ['cost' => '680000', 'suggested_price' => '900000', 'quantity' => '4']], link: $link);
    $prices->record($other, [$otherOffer->id => ['cost' => '1000']]);
    SupplierPriceLink::factory()->create(['supplier_id' => $other->id]);

    $this->artisan('icomez:reiniciar-costos-proveedor', ['proveedor' => 'variedades castaño', '--force' => true])->assertSuccessful();

    expect(SupplierPriceLink::query()->where('supplier_id', $supplier->id)->count())->toBe(0)
        ->and($offer->fresh())->cost->toBe(0)->cost_pending->toBeTrue()->reference_price->toBeNull()->reported_quantity->toBeNull()
        ->and(OfferCostChange::query()->where('supplier_offer_id', $offer->id)->count())->toBe(0)
        ->and(CatalogChange::query()->where('supplier_offer_id', $offer->id)->count())->toBe(0)
        ->and($otherOffer->fresh()->cost)->toBe(1000)
        ->and(SupplierPriceLink::query()->where('supplier_id', $other->id)->count())->toBe(1);
});

it('el proveedor escribe la referencia de un producto que no la tiene, pero no cambia la que ya existe', function () {
    actingAsRole('admin');
    $supplier = Supplier::factory()->create();
    $missing = pendingOffer($supplier);
    $missing->variant->product->forceFill(['reference' => null])->save();
    $existing = pendingOffer($supplier);
    $existing->variant->product->forceFill(['reference' => 'ORIG-1'])->save();
    $link = SupplierPriceLink::factory()->create(['supplier_id' => $supplier->id]);
    auth()->logout();

    Livewire::test(PriceSheet::class, ['token' => $link->token])
        ->assertSeeHtml('wire:model="rows.'.$missing->id.'.reference"')
        ->assertDontSeeHtml('wire:model="rows.'.$existing->id.'.reference"')
        ->set("rows.{$missing->id}.reference", 'PR-ROJO')
        ->call('save')
        ->assertSee('Guardamos 1 producto.');

    $result = app(SupplierPrices::class)->record($supplier, [$existing->id => ['reference' => 'OTRA']], link: $link);

    expect($missing->variant->product->fresh()->reference)->toBe('PR-ROJO')
        ->and($existing->variant->product->fresh()->reference)->toBe('ORIG-1')
        ->and($result['saved'])->toBe(0);
});

it('el Excel sale en el mismo orden y filtro que la hoja, con la prioridad primero', function () {
    $user = actingAsRole('admin');
    $supplier = Supplier::factory()->create();
    $first = pendingOffer($supplier);
    $second = pendingOffer($supplier);
    $priced = pendingOffer($supplier);
    $priced->forceFill(['cost' => 5_000, 'cost_pending' => false])->save();
    $prices = app(SupplierPrices::class);
    $prices->requestPrices($supplier, $user, [$second->id, $priced->id]);
    $link = $prices->requestPrices($supplier, $user, [$first->id])['link']->fresh();

    $rows = iterator_to_array($prices->sheetRows($supplier, $link->offer_ids, $link->priorities(), onlyPending: true), false);

    expect(SupplierPrices::columns($link->priorities())[0])->toBe('Prioridad')
        ->and(array_column($rows, 1))->toBe([$second->code, $first->code])
        ->and(array_column($rows, 0))->toBe(['Prioridad 1', 'Prioridad 2']);
});

it('«Lo que registró» muestra lo que el proveedor guardó en su enlace y lo que dejó sin costo (D-60)', function () {
    $user = actingAsRole('admin');
    $supplier = Supplier::factory()->create();
    $noCost = pendingOffer($supplier, ['supplier_reference' => 'SINCOSTO-1']);
    $withCost = pendingOffer($supplier, ['supplier_reference' => 'CONCOSTO-1']);
    $waiting = pendingOffer($supplier, ['supplier_reference' => 'ESPERA-1']);

    // El proveedor responde por su enlace: a uno le pone costo, al otro solo precio sugerido y cantidad.
    app(SupplierPrices::class)->record($supplier, [
        $noCost->id => ['cost' => '', 'suggested_price' => '25.000', 'available' => true, 'quantity' => '4'],
        $withCost->id => ['cost' => '12.000', 'suggested_price' => '', 'available' => true, 'quantity' => ''],
    ]);

    Livewire::test(SupplierPriceResponses::class, ['record' => $supplier->id])
        ->assertOk()
        ->assertSet('activeTab', 'without_cost')
        ->assertCanSeeTableRecords([$noCost])
        ->assertCanNotSeeTableRecords([$withCost, $waiting])
        ->assertSee('Sin costo')
        ->assertSee('$25.000')
        ->set('activeTab', 'answered')
        ->assertCanSeeTableRecords([$noCost, $withCost])
        ->assertCanNotSeeTableRecords([$waiting])
        ->set('activeTab', 'waiting')
        ->assertCanSeeTableRecords([$waiting])
        ->assertCanNotSeeTableRecords([$noCost, $withCost]);

    Livewire::test(EditSupplier::class, ['record' => $supplier->id])->assertActionVisible('responses');
});

it('quien no ve costos no entra a «Lo que registró» (D-60)', function () {
    actingAsRole('marketing');
    $supplier = Supplier::factory()->create();

    Livewire::test(SupplierPriceResponses::class, ['record' => $supplier->id])->assertForbidden();
});
