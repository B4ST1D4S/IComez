<?php

use App\Domain\Catalog\CatalogAutopilot;
use App\Domain\Deliveries\Actions\AssignCourier;
use App\Domain\Deliveries\Actions\CompleteDelivery;
use App\Domain\Deliveries\Actions\StartDelivery;
use App\Domain\Orders\Actions\ChangeLogisticsStatus;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\Actions\RegisterShipment;
use App\Domain\Orders\Actions\ReviewPayment;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Orders\StockCheckers\StockCheckFailed;
use App\Domain\Orders\StockCheckers\SupplierStockChecker;
use App\Domain\Orders\SupplierConfirmations;
use App\Enums\AvailabilityStatus;
use App\Enums\CatalogChangeType;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\ProductStatus;
use App\Enums\SupplierConfirmationStatus;
use App\Livewire\Store\TrackingStatus;
use App\Models\CatalogChange;
use App\Models\CatalogSource;
use App\Models\CatalogSourceCategory;
use App\Models\CatalogSourceItem;
use App\Models\CatalogSyncRun;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\ShippingZone;
use App\Models\Supplier;
use App\Models\SupplierConfirmation;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\MediaStorage;
use App\Support\WhatsApp;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Pedido de un producto del proveedor (sin stock propio), con consulta abierta. */
function supplierOrder(int $price = 119_000): Order
{
    $variant = sellableVariant($price);
    $supplier = $variant->preferredOffer->supplier;
    $supplier->contacts()->create(['name' => 'Ventas', 'whatsapp' => '3104445566', 'is_primary' => true]);

    return placeOrder([$variant->id => 2]);
}

function adminUser(): User
{
    $user = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->id()]);
    $user->assignRole('admin');

    return $user;
}

beforeEach(fn () => Storage::fake(MediaStorage::PRIVATE_DISK));

it('cada pedido con productos del proveedor le pregunta la existencia por un enlace sin datos del cliente', function () {
    storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();
    $order = supplierOrder();
    $confirmation = SupplierConfirmation::query()->sole();

    expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($confirmation->status)->toBe(SupplierConfirmationStatus::Pending)
        ->and($confirmation->items[0]['quantity'])->toBe(2)
        ->and(SupplierConfirmations::whatsappLink($confirmation))->toStartWith('https://wa.me/573104445566?text=')
        ->and(SupplierConfirmations::whatsappMessage($confirmation))->toContain($confirmation->publicUrl())->not->toContain('Laura');

    $this->get($confirmation->publicUrl())->assertOk()
        ->assertSee('Sí hay')
        ->assertDontSee('Laura')
        ->assertDontSee('573001112233')
        ->assertDontSee('119.000');

    $itemId = $confirmation->items[0]['order_item_id'];
    $this->post(route('supplier.confirmation.respond', $confirmation->token), ['items' => [$itemId => 'yes']])->assertRedirect();

    expect($confirmation->fresh()->status)->toBe(SupplierConfirmationStatus::Confirmed)
        ->and($confirmation->fresh()->responded_via)->toBe('link')
        ->and($order->fresh()->status)->toBe(OrderStatus::Confirmed);
});

it('si el proveedor no tiene todo, el pedido queda pendiente y no se puede responder con el enlace vencido', function () {
    storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();
    $order = supplierOrder();
    $confirmation = SupplierConfirmation::query()->sole();
    $itemId = $confirmation->items[0]['order_item_id'];

    app(SupplierConfirmations::class)->respond($confirmation, [$itemId => false], 'link');

    expect($confirmation->fresh()->status)->toBe(SupplierConfirmationStatus::Unavailable)
        ->and($order->fresh()->status)->toBe(OrderStatus::Pending);

    $confirmation->forceFill(['expires_at' => now()->subMinute()])->save();

    expect(fn () => app(SupplierConfirmations::class)->respond($confirmation->fresh(), [$itemId => true], 'link'))
        ->toThrow(OrderRuleException::class, 'venció');
});

it('con API del proveedor confirma solo; si la API falla, le pregunta por enlace', function () {
    storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();

    $checker = new class implements SupplierStockChecker
    {
        public static bool $fail = false;

        public function supports(Supplier $supplier): bool
        {
            return true;
        }

        public function check(Supplier $supplier, array $quantities): array
        {
            if (self::$fail) {
                throw new StockCheckFailed('Sin respuesta');
            }

            return array_map(fn () => true, $quantities);
        }
    };
    app()->instance($checker::class, $checker);
    config(['icomez.stock_checkers' => [$checker::class]]);
    Supplier::query()->update(['stock_confirmation_mode' => 'api']);

    $variant = sellableVariant();
    $variant->preferredOffer->forceFill(['supplier_reference' => 'REF-1'])->save();
    $variant->preferredOffer->supplier->forceFill(['stock_confirmation_mode' => 'api'])->save();
    $auto = placeOrder([$variant->id => 1]);

    expect($auto->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and(SupplierConfirmation::query()->where('order_id', $auto->id)->sole()->responded_via)->toBe('api');

    $checker::$fail = true;
    $variant2 = sellableVariant();
    $variant2->preferredOffer->forceFill(['supplier_reference' => 'REF-2'])->save();
    $variant2->preferredOffer->supplier->forceFill(['stock_confirmation_mode' => 'api'])->save();
    $asked = placeOrder([$variant2->id => 1], phone: '573005556677');

    expect($asked->fresh()->status)->toBe(OrderStatus::Pending)
        ->and(SupplierConfirmation::query()->where('order_id', $asked->id)->sole()->status)->toBe(SupplierConfirmationStatus::Pending);
});

it('no despacha sin guía; al registrar la guía queda despachado y el cliente la ve', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => true]);
    $order = supplierOrder();
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $user);
    app(ChangeLogisticsStatus::class)->handle($order->fresh(), LogisticsStatus::Preparing, $user);

    expect(fn () => app(ChangeLogisticsStatus::class)->handle($order->fresh(), LogisticsStatus::Dispatched, $user))
        ->toThrow(OrderRuleException::class, 'guía');

    expect(fn () => app(RegisterShipment::class)->handle($order->fresh(), 'Servientrega', '123', 'no-existe.jpg', $user))
        ->toThrow(OrderRuleException::class);

    $path = UploadedFile::fake()->image('guia.jpg')->store('shipping-guides', MediaStorage::PRIVATE_DISK);
    $shipment = app(RegisterShipment::class)->handle($order->fresh(), 'Servientrega', '2045 778 991', $path, $user);

    expect($shipment->tracking_number)->toBe('2045778991')
        ->and($shipment->trackingUrl())->toContain('2045778991')
        ->and($order->fresh()->logistics_status)->toBe(LogisticsStatus::Dispatched);

    Livewire::test(TrackingStatus::class, ['token' => $order->tracking_token])->assertSee('Guía Servientrega')->assertSee('2045778991');
});

it('una devolución exige guía o nota', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => true]);
    $order = supplierOrder();
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $user);
    withGuide($order);
    foreach ([LogisticsStatus::Preparing, LogisticsStatus::Dispatched, LogisticsStatus::Delivered] as $status) {
        app(ChangeLogisticsStatus::class)->handle($order->fresh(), $status, $user);
    }

    expect(fn () => app(ChangeLogisticsStatus::class)->handle($order->fresh(), LogisticsStatus::Returned, $user))
        ->toThrow(OrderRuleException::class, 'devolución');

    Shipment::factory()->create(['order_id' => $order->id, 'organization_id' => $order->organization_id, 'kind' => 'return']);

    expect(app(ChangeLogisticsStatus::class)->handle($order->fresh(), LogisticsStatus::Returned, $user)->logistics_status)->toBe(LogisticsStatus::Returned);
});

it('el cliente ve los datos de pago y sube su comprobante; al aprobarlo y entregar, el pedido se completa solo', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => true, 'bank_name' => 'Bancolombia', 'bank_account_type' => 'Ahorros', 'bank_account_number' => '123-456789-00', 'nequi_number' => '3001234567', 'bre_b_key' => '@icomez']);
    $order = supplierOrder();

    Livewire::test(TrackingStatus::class, ['token' => $order->tracking_token])->assertDontSee('Bancolombia');

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $user);

    Livewire::test(TrackingStatus::class, ['token' => $order->tracking_token])
        ->assertSee('Bancolombia')->assertSee('Nequi 3001234567')->assertSee('Llave Bre-B @icomez')
        ->set('proof', UploadedFile::fake()->image('comprobante.jpg'))
        ->set('proofReference', 'M123456')
        ->call('submitProof')
        ->assertHasNoErrors()
        ->assertSee('Recibimos tu comprobante');

    $payment = Payment::query()->sole();

    expect($payment->source)->toBe('customer')
        ->and($payment->status)->toBe(PaymentRecordStatus::PendingReview)
        ->and($payment->amount)->toBe($order->fresh()->total)
        ->and(WhatsApp::statusUpdateMessage($order->fresh()))->toContain('Bancolombia');

    withGuide($order);
    foreach ([LogisticsStatus::Preparing, LogisticsStatus::Dispatched, LogisticsStatus::Delivered] as $status) {
        app(ChangeLogisticsStatus::class)->handle($order->fresh(), $status, $user);
    }

    expect($order->fresh()->status)->toBe(OrderStatus::InProgress);

    app(ReviewPayment::class)->handle($payment, true, $user);

    expect($order->fresh()->status)->toBe(OrderStatus::Completed);
});

it('contra entrega: el mensajero registra el efectivo y al aprobarlo el pedido se completa', function () {
    $admin = actingAsRole('admin', ['is_vat_responsible' => true]);
    $courier = User::factory()->create(['organization_id' => $admin->organization_id]);
    $courier->assignRole('courier');
    $zone = ShippingZone::factory()->create(['fee' => 8_000, 'allows_cash_on_delivery' => true]);
    $order = placeOrder([sellableVariant(50_000)->id => 1], $zone, PaymentMethod::CashOnDelivery);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $admin);
    $delivery = app(StartDelivery::class)->handle(app(AssignCourier::class)->handle($order->fresh(), $courier, $admin), $courier, 30, false);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==').str_repeat("\0", 120);

    expect(fn () => app(CompleteDelivery::class)->handle($delivery, $courier, 'Laura Gómez', UploadedFile::fake()->image('e.jpg'), $png))
        ->toThrow(OrderRuleException::class, 'cuánto cobraste');

    app(CompleteDelivery::class)->handle($delivery->fresh(), $courier, 'Laura Gómez', UploadedFile::fake()->image('e.jpg'), $png, collectedAmount: $order->total);
    $payment = Payment::query()->sole();

    expect($payment->source)->toBe('courier')->and($payment->amount)->toBe($order->total)
        ->and($order->fresh()->status)->toBe(OrderStatus::InProgress);

    app(ReviewPayment::class)->handle($payment, true, $admin);

    expect($order->fresh()->status)->toBe(OrderStatus::Completed);
});

it('el piloto sube el precio si el costo lo deja bajo el mínimo, agota y reactiva solo', function () {
    actingAsRole('admin', ['is_vat_responsible' => true]);
    $variant = sellableVariant(80_000, productAttributes: ['margin_percent' => '30']);
    $product = $variant->product;
    $offer = $variant->preferredOffer;
    $source = CatalogSource::factory()->create();
    $offer->forceFill(['cost' => 90_000, 'availability_status' => AvailabilityStatus::OutOfStock])->save();
    $run = CatalogSyncRun::query()->create(['organization_id' => $product->organization_id, 'catalog_source_id' => $source->id, 'status' => 'ok', 'started_at' => now()]);
    foreach ([CatalogChangeType::CostUp, CatalogChangeType::OutOfStock] as $type) {
        CatalogChange::factory()->create(['catalog_source_id' => $source->id, 'catalog_sync_run_id' => $run->id, 'product_id' => $product->id, 'type' => $type]);
    }

    $result = app(CatalogAutopilot::class)->afterSync($run);
    $product->refresh();

    expect($result['repriced'])->toBe(1)
        ->and($result['paused'])->toBe(1)
        ->and($variant->fresh()->price)->toBeGreaterThan(80_000)
        ->and($variant->priceChanges()->first()->reason)->toBe(CatalogAutopilot::REASON_REPRICE)
        ->and($product->status)->toBe(ProductStatus::OutOfStock)
        ->and($product->auto_paused_at)->not->toBeNull()
        ->and(CatalogChange::query()->whereNull('reviewed_at')->count())->toBe(0);

    $offer->forceFill(['availability_status' => AvailabilityStatus::ReportedAvailable])->save();
    $back = CatalogSyncRun::query()->create(['organization_id' => $product->organization_id, 'catalog_source_id' => $source->id, 'status' => 'ok', 'started_at' => now()]);
    CatalogChange::factory()->create(['catalog_source_id' => $source->id, 'catalog_sync_run_id' => $back->id, 'product_id' => $product->id, 'type' => CatalogChangeType::BackInStock]);

    expect(app(CatalogAutopilot::class)->afterSync($back)['resumed'])->toBe(1)
        ->and($product->fresh()->status)->toBe(ProductStatus::Published)
        ->and($product->fresh()->auto_paused_at)->toBeNull();
});

it('publica solo lo importado de categorías con «Publicar solo» cuando ya tiene foto', function () {
    actingAsRole('admin', ['is_vat_responsible' => true]);
    $category = Category::factory()->create(['margin_percent' => '30', 'tax_rate' => '19']);
    $variant = sellableVariant(119_000, productAttributes: ['category_id' => $category->id]);
    $product = $variant->product;
    $product->forceFill(['status' => ProductStatus::Imported, 'published_at' => null])->save();
    $variant->forceFill(['price' => null])->save();
    $item = CatalogSourceItem::factory()->create(['supplier_offer_id' => $variant->preferred_offer_id, 'external_category' => 'JUGUETERIA']);
    (new CatalogSourceCategory(['external_name' => 'JUGUETERIA', 'category_id' => $category->id, 'import_enabled' => true, 'auto_publish' => true]))
        ->forceFill(['catalog_source_id' => $item->catalog_source_id])->save();

    expect(app(CatalogAutopilot::class)->publishReady())->toBe(0);

    $product->images()->create(['path' => 'products/foto.jpg', 'alt' => 'Foto', 'sort_order' => 0]);

    expect(app(CatalogAutopilot::class)->publishReady())->toBe(1)
        ->and($product->fresh()->status)->toBe(ProductStatus::Published)
        ->and($variant->fresh()->price)->not->toBeNull();
});

it('proveedor «si está en su catálogo hay existencias»: confirma solo; si no alcanza o no está publicado, le pregunta', function () {
    storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();

    $variant = sellableVariant();
    $variant->preferredOffer->forceFill(['availability_status' => AvailabilityStatus::ReportedAvailable, 'reported_quantity' => 5])->save();
    $variant->preferredOffer->supplier->forceFill(['stock_confirmation_mode' => 'catalog'])->save();
    $auto = placeOrder([$variant->id => 2]);
    $confirmation = SupplierConfirmation::query()->where('order_id', $auto->id)->sole();

    expect($auto->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($confirmation->status)->toBe(SupplierConfirmationStatus::Confirmed)
        ->and($confirmation->responded_via)->toBe('catalog');

    // Pide más de lo que reporta su catálogo: se le pregunta por el enlace.
    $short = sellableVariant();
    $short->preferredOffer->forceFill(['availability_status' => AvailabilityStatus::ReportedAvailable, 'reported_quantity' => 1])->save();
    $short->preferredOffer->supplier->forceFill(['stock_confirmation_mode' => 'catalog'])->save();
    $asked = placeOrder([$short->id => 3], phone: '573005556677');

    expect($asked->fresh()->status)->toBe(OrderStatus::Pending)
        ->and(SupplierConfirmation::query()->where('order_id', $asked->id)->sole()->status)->toBe(SupplierConfirmationStatus::Pending);
});

it('en el enlace el proveedor puede marcar todo disponible de una vez', function () {
    storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();
    supplierOrder();
    $confirmation = SupplierConfirmation::query()->sole();

    $this->get($confirmation->publicUrl())->assertOk()
        ->assertSee('Todo disponible')
        ->assertSee('Nada disponible')
        ->assertSee('O marca producto por producto');
});

it('según la ficha se le pregunta con el enlace de IComez, solo por WhatsApp o no se le pregunta', function () {
    storefrontOrganization();
    (new RolesAndPermissionsSeeder)->run();
    supplierOrder();
    $confirmation = SupplierConfirmation::query()->sole();
    $supplier = $confirmation->supplier;

    expect(SupplierConfirmations::whatsappMessage($confirmation))->toContain($confirmation->publicUrl());

    $supplier->forceFill(['stock_question_channel' => 'whatsapp'])->save();
    $confirmation->refresh();
    expect(SupplierConfirmations::whatsappMessage($confirmation))->not->toContain($confirmation->publicUrl())->toContain('Respóndenos por aquí')
        ->and(SupplierConfirmations::whatsappLink($confirmation))->toStartWith('https://wa.me/573104445566');

    $supplier->forceFill(['stock_question_channel' => 'none'])->save();
    expect(SupplierConfirmations::whatsappLink($confirmation->refresh()))->toBeNull();
});
