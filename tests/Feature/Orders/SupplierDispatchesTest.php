<?php

use App\Domain\Orders\OrderRuleException;
use App\Domain\Orders\SupplierDispatches;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\SupplierDispatchStatus;
use App\Filament\Resources\SupplierDispatches\Pages\ListSupplierDispatches;
use App\Filament\Resources\Suppliers\Pages\EditSupplier;
use App\Livewire\Store\Cart;
use App\Livewire\Supplier\DispatchGuides;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use App\Models\SupplierDispatch;
use App\Notifications\SupplierDispatchCreated;
use App\Notifications\SupplierDispatchMail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(fn () => Notification::fake());

/** Producto de un proveedor que despacha él mismo con contra entrega (como Viral Tech). */
function selfDispatchingVariant(int $price = 50_000): ProductVariant
{
    $variant = sellableVariant(price: $price);
    $offer = $variant->preferredOffer;
    $offer->forceFill(['supplier_reference' => 'BSB-544'])->save();
    $offer->supplier->forceFill(['name' => 'Viral Tech', 'dispatch_payment_methods' => ['cash_on_delivery'], 'dispatch_fee' => 7_000])->save();
    $offer->supplier->contacts()->create(['name' => 'Despachos', 'email' => 'guias@viraltech.test', 'whatsapp' => '3104445566', 'is_primary' => true]);

    return $variant->fresh();
}

function codOrder(ProductVariant $variant, int $quantity = 1): Order
{
    return placeOrder([$variant->id => $quantity], ShippingZone::query()->firstOrCreate(['name' => 'Cali'], ['fee' => 8_000, 'allows_cash_on_delivery' => true, 'is_active' => true, 'delivery_estimate' => '24 a 48 horas']), PaymentMethod::CashOnDelivery);
}

it('al pedir contra entrega crea la guía con los datos del formulario y avisa al proveedor', function () {
    actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant(), 2);

    $dispatch = SupplierDispatch::query()->sole();

    expect($dispatch->code)->toStartWith('GUIA-')
        ->and($dispatch->status)->toBe(SupplierDispatchStatus::Pending)
        ->and($dispatch->city)->toBe('Cali')
        ->and($dispatch->customer_name)->toBe('Laura Gómez')
        ->and($dispatch->neighborhood)->toBe('San Fernando')
        ->and($dispatch->items[0]['reference'])->toBe('BSB-544')
        ->and($dispatch->units())->toBe(2)
        ->and($dispatch->amount_to_collect)->toBe($order->total)
        ->and($dispatch->shipping_charged)->toBe(8_000)
        ->and($dispatch->products_cost)->toBe(140_000)
        ->and($dispatch->delivery_fee)->toBe(7_000)
        ->and($dispatch->profit())->toBe($order->total - 140_000 - 7_000)
        ->and($dispatch->email_sent_at)->not->toBeNull()
        ->and($dispatch->supplier->dispatch_token)->not->toBeEmpty();

    Notification::assertSentOnDemand(SupplierDispatchMail::class, fn ($notification, array $channels, $notifiable) => $notifiable->routes['mail'] === 'guias@viraltech.test');
    Notification::assertSentTo(auth()->user(), SupplierDispatchCreated::class);

    $message = app(SupplierDispatches::class)->message($dispatch);
    expect($message)->toContain('CIUDAD: Cali', 'NOMBRE DEL CLIENTE: Laura Gómez', 'NÚMERO DEL CLIENTE: 3001112233', 'ID BSB-544', 'VALOR A COBRAR', 'NOTAS/NOVEDADES')
        ->and(app(SupplierDispatches::class)->whatsappLink($dispatch))->toContain('573104445566');
});

it('la guía lleva la ubicación GPS que compartió el cliente', function () {
    actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $order->forceFill(['delivery_lat' => '3.437220', 'delivery_lng' => '-76.522499'])->save();
    $dispatch = SupplierDispatch::query()->sole();

    expect(app(SupplierDispatches::class)->message($dispatch->fresh()))->toContain('UBICACIÓN (GPS del cliente): https://www.google.com/maps?q=3.437220,-76.522499');

    auth()->logout();
    Livewire::test(DispatchGuides::class, ['token' => $dispatch->supplier->dispatch_token])->assertSee('Ver ubicación');
});

it('no crea guía con otro método de pago ni para proveedores que no despachan', function () {
    actingAsRole('admin');
    placeOrder([selfDispatchingVariant()->id => 1], method: PaymentMethod::BankTransfer);
    codOrder(sellableVariant());

    expect(SupplierDispatch::query()->count())->toBe(0);
});

it('el proveedor gestiona la guía desde su enlace y el pedido avanza solo', function () {
    actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    auth()->logout();

    $component = Livewire::test(DispatchGuides::class, ['token' => $dispatch->supplier->dispatch_token])
        ->assertSee($dispatch->code)
        ->assertSee('San Fernando')
        ->call('move', $dispatch->id, 'accepted')
        ->assertHasNoErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);

    $component->call('move', $dispatch->id, 'dispatched');
    expect($order->fresh()->logistics_status)->toBe(LogisticsStatus::Dispatched);

    $component->call('move', $dispatch->id, 'delivered');
    $order->refresh();
    $payment = $order->payments()->sole();

    expect($order->logistics_status)->toBe(LogisticsStatus::Delivered)
        ->and($payment->source)->toBe('supplier')
        ->and($payment->status)->toBe(PaymentRecordStatus::PendingReview)
        ->and($payment->amount)->toBe($order->total)
        ->and($dispatch->fresh()->awaitsSettlement())->toBeTrue()
        ->and(collect($dispatch->fresh()->history)->pluck('to')->all())->toBe(['pending', 'accepted', 'dispatched', 'delivered']);
});

it('al marcar «Pagadas por el proveedor» aprueba el pago y completa el pedido', function () {
    $user = actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $service = app(SupplierDispatches::class);

    foreach ([SupplierDispatchStatus::Accepted, SupplierDispatchStatus::Dispatched, SupplierDispatchStatus::Delivered] as $status) {
        $service->transition($dispatch, $status, null, via: 'link');
    }

    expect($service->settle([$dispatch->fresh()], $user, 'Nequi 123'))->toBe(1);

    $dispatch->refresh();
    expect($dispatch->settled_at)->not->toBeNull()
        ->and($dispatch->settlement_reference)->toBe('Nequi 123')
        ->and($dispatch->payment->status)->toBe(PaymentRecordStatus::Approved)
        ->and($order->fresh()->status)->toBe(OrderStatus::Completed)
        ->and($service->settle([$dispatch], $user))->toBe(0);
});

it('la novedad, la devolución y «sin existencia» exigen nota', function () {
    actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $service = app(SupplierDispatches::class);

    expect(fn () => $service->transition($dispatch, SupplierDispatchStatus::Rejected, null))->toThrow(OrderRuleException::class, 'nota');

    $service->transition($dispatch, SupplierDispatchStatus::Dispatched, null);
    expect(fn () => $service->transition($dispatch, SupplierDispatchStatus::Incident, null))->toThrow(OrderRuleException::class)
        ->and(fn () => $service->transition($dispatch, SupplierDispatchStatus::Returned, null, 'No estaba'))->toThrow(OrderRuleException::class, 'no se puede');

    $service->transition($dispatch, SupplierDispatchStatus::Incident, null, 'Cliente no contesta');
    expect($dispatch->fresh()->status)->toBe(SupplierDispatchStatus::Incident)
        ->and($dispatch->fresh()->last_note)->toBe('Cliente no contesta');
});

it('«sin existencia» deja el pedido bloqueado por el proveedor', function () {
    actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());

    app(SupplierDispatches::class)->transition(SupplierDispatch::query()->sole(), SupplierDispatchStatus::Rejected, null, 'Agotado');

    expect($order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($order->fresh()->supplierConfirmations()->sole()->status->value)->not->toBe('confirmed');
});

it('el enlace del proveedor solo muestra sus guías y un token falso no entra', function () {
    actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $other = SupplierDispatch::factory()->create(['organization_id' => auth()->user()->organization_id]);
    $mine = SupplierDispatch::query()->where('id', '!=', $other->id)->sole();
    auth()->logout();

    Livewire::test(DispatchGuides::class, ['token' => $mine->supplier->dispatch_token])
        ->assertSee($mine->code)
        ->assertDontSee($other->code)
        ->call('move', $other->id, 'accepted');

    expect($other->fresh()->status)->toBe(SupplierDispatchStatus::Pending);

    $this->get(route('supplier.dispatches', str_repeat('x', 64)))->assertNotFound();
});

it('el panel lista las guías y oculta costos a quien no puede verlos', function () {
    actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();

    Livewire::test(ListSupplierDispatches::class)
        ->assertCanSeeTableRecords([$dispatch])
        ->assertTableColumnVisible('products_cost');

    actingAsRole('customer_service');
    Livewire::test(ListSupplierDispatches::class)->assertTableColumnHidden('products_cost');
});

it('el contra entrega exige el barrio en la compra', function () {
    storefrontOrganization();
    $zone = ShippingZone::factory()->create(['allows_cash_on_delivery' => true]);

    Livewire::test(Cart::class)
        ->set('zoneId', $zone->id)
        ->set('name', 'Laura Gómez')
        ->set('phone', '300 111 2233')
        ->set('address', 'Calle 5 # 38-25')
        ->set('neighborhood', '')
        ->set('paymentMethod', 'cash_on_delivery')
        ->set('acceptsPolicy', true)
        ->call('placeOrder')
        ->assertHasErrors(['neighborhood' => 'required']);
});

it('el domicilio de la guía sale de la tarifa del proveedor en la zona del cliente', function () {
    actingAsRole('admin');
    $variant = selfDispatchingVariant();
    $supplier = $variant->preferredOffer->supplier;
    $cali = ShippingZone::factory()->create(['name' => 'Cali', 'fee' => 12_000, 'allows_cash_on_delivery' => true]);
    $jamundi = ShippingZone::factory()->create(['name' => 'Jamundí', 'fee' => 20_000, 'allows_cash_on_delivery' => true]);
    $palmira = ShippingZone::factory()->create(['name' => 'Palmira', 'fee' => 25_000, 'allows_cash_on_delivery' => true]);
    $supplier->zoneFees()->create(['shipping_zone_id' => $cali->id, 'fee' => 12_000]);
    $supplier->zoneFees()->create(['shipping_zone_id' => $jamundi->id, 'fee' => 25_000]);

    placeOrder([$variant->id => 1], $cali, PaymentMethod::CashOnDelivery);
    placeOrder([$variant->id => 1], $jamundi, PaymentMethod::CashOnDelivery);
    placeOrder([$variant->id => 1], $palmira, PaymentMethod::CashOnDelivery);
    [$inCali, $inJamundi, $inPalmira] = SupplierDispatch::query()->orderBy('id')->get()->all();

    expect([$inCali->delivery_fee, $inCali->delivery_fee_source, $inCali->shippingDifference()])->toBe([12_000, 'zone', 0])
        ->and([$inJamundi->delivery_fee, $inJamundi->delivery_fee_source, $inJamundi->shippingDifference()])->toBe([25_000, 'zone', -5_000])
        ->and([$inPalmira->delivery_fee, $inPalmira->delivery_fee_source])->toBe([7_000, 'general'])
        ->and($inJamundi->profit())->toBe($inJamundi->amount_to_collect - $inJamundi->products_cost - 25_000);
});

it('una zona no puede tener dos tarifas del mismo proveedor', function () {
    actingAsRole('admin');
    $supplier = selfDispatchingVariant()->preferredOffer->supplier;
    $zone = ShippingZone::factory()->create();
    $supplier->zoneFees()->create(['shipping_zone_id' => $zone->id, 'fee' => 12_000]);

    expect(fn () => $supplier->zoneFees()->create(['shipping_zone_id' => $zone->id, 'fee' => 15_000]))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('corregir el domicilio de una guía exige motivo, queda en el historial y no se pisa', function () {
    $user = actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $service = app(SupplierDispatches::class);

    expect(fn () => $service->changeDeliveryFee($dispatch, 30_000, $user, ''))->toThrow(OrderRuleException::class, 'nota')
        ->and(fn () => $service->changeDeliveryFee($dispatch, -1, $user, 'x'))->toThrow(OrderRuleException::class);

    $service->changeDeliveryFee($dispatch, 30_000, $user, 'Barrio fuera de su zona');
    $service->createFor($order->fresh());
    $dispatch->refresh();

    expect($dispatch->delivery_fee)->toBe(30_000)
        ->and($dispatch->delivery_fee_source)->toBe('manual')
        ->and(collect($dispatch->history)->last()['note'])->toBe('Domicilio $7.000 → $30.000: Barrio fuera de su zona');

    $salesUser = actingAsRole('customer_service');
    expect(fn () => $service->changeDeliveryFee($dispatch, 5_000, $salesUser, 'x'))->toThrow(OrderRuleException::class, 'permiso');
});

it('no se cambia el domicilio de una guía ya pagada por el proveedor', function () {
    $user = actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $service = app(SupplierDispatches::class);

    foreach ([SupplierDispatchStatus::Accepted, SupplierDispatchStatus::Dispatched, SupplierDispatchStatus::Delivered] as $status) {
        $service->transition($dispatch, $status, null);
    }
    $service->settle([$dispatch->fresh()], $user);

    expect(fn () => $service->changeDeliveryFee($dispatch->fresh(), 1_000, $user, 'Tarde'))->toThrow(OrderRuleException::class, 'liquidó');
});

it('en la ficha del proveedor las zonas salen de Zonas de envío y solo se escribe su tarifa', function () {
    actingAsRole('admin');
    $supplier = selfDispatchingVariant()->preferredOffer->supplier;
    $yumbo = ShippingZone::factory()->create(['name' => 'Yumbo', 'fee' => 15_000, 'is_active' => true]);
    $bonanza = ShippingZone::factory()->create(['name' => 'Bonanza', 'fee' => 22_000, 'is_active' => true]);
    $supplier->zoneFees()->create(['shipping_zone_id' => $bonanza->id, 'fee' => 25_000]);

    Livewire::test(EditSupplier::class, ['record' => $supplier->getRouteKey()])
        ->assertFormFieldExists("zone_fee_{$yumbo->id}")
        ->assertSchemaStateSet(["zone_fee_{$bonanza->id}" => 25_000])
        ->assertSee('pierdes $3.000 por entrega', false)
        ->fillForm(["zone_fee_{$yumbo->id}" => '18000', "zone_fee_{$bonanza->id}" => ''])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($supplier->zoneFees()->pluck('fee', 'shipping_zone_id')->all())->toBe([$yumbo->id => 18_000]);
});
