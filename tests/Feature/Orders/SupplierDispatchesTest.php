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
use App\Livewire\Store\TrackingStatus;
use App\Livewire\Supplier\DispatchGuides;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\ShippingZone;
use App\Models\SupplierConfirmation;
use App\Models\SupplierDispatch;
use App\Models\User;
use App\Notifications\SupplierDispatchCreated;
use App\Notifications\SupplierDispatchMail;
use App\Notifications\SupplierDispatchUpdated;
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

it('reporta novedad antes de despachar sin mover el pedido y avisa al equipo', function () {
    $admin = actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $service = app(SupplierDispatches::class);
    auth()->logout();

    Livewire::test(DispatchGuides::class, ['token' => $dispatch->supplier->dispatch_token])
        ->assertSee('Reportar novedad')
        ->set("notes.{$dispatch->id}", 'Cliente no contesta, zona de riesgo: cuadrar punto seguro')
        ->call('move', $dispatch->id, 'incident')
        ->assertSee('«Novedad»', false);

    $dispatch->refresh();
    expect($dispatch->status)->toBe(SupplierDispatchStatus::Incident)
        ->and($order->fresh()->logistics_status)->toBe(LogisticsStatus::PendingDispatch)
        ->and($dispatch->nextStates())->toBe([SupplierDispatchStatus::Accepted, SupplierDispatchStatus::Dispatched, SupplierDispatchStatus::Rejected, SupplierDispatchStatus::Cancelled]);
    Notification::assertSentTo($admin, SupplierDispatchUpdated::class);
    expect(fn () => $service->transition($dispatch, SupplierDispatchStatus::Returned, null, 'x'))->toThrow(OrderRuleException::class);

    $service->transition($dispatch, SupplierDispatchStatus::Accepted, null);
    $service->transition($dispatch, SupplierDispatchStatus::Dispatched, null);

    expect($order->fresh()->status)->not->toBe(OrderStatus::Pending)
        ->and($order->fresh()->logistics_status)->toBe(LogisticsStatus::Dispatched);
});

it('una novedad con el paquete en la calle sí mueve el pedido y permite devolver', function () {
    actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $service = app(SupplierDispatches::class);

    $service->transition($dispatch, SupplierDispatchStatus::Dispatched, null);
    $service->transition($dispatch, SupplierDispatchStatus::Incident, null, 'No estaba en casa');

    expect($order->fresh()->logistics_status)->toBe(LogisticsStatus::Incident)
        ->and($dispatch->fresh()->nextStates())->toBe([SupplierDispatchStatus::Dispatched, SupplierDispatchStatus::Delivered, SupplierDispatchStatus::Returned]);
});

it('el proveedor deja solo una nota sin cambiar el estado', function () {
    actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    auth()->logout();

    Livewire::test(DispatchGuides::class, ['token' => $dispatch->supplier->dispatch_token])
        ->call('annotate', $dispatch->id)
        ->assertSee('Escribe la nota')
        ->set("notes.{$dispatch->id}", 'Recibe la hermana, después de las 3 pm')
        ->call('annotate', $dispatch->id)
        ->assertSee('nota guardada');

    $dispatch->refresh();
    expect($dispatch->status)->toBe(SupplierDispatchStatus::Pending)
        ->and($dispatch->last_note)->toBe('Recibe la hermana, después de las 3 pm')
        ->and(collect($dispatch->history)->last())->toMatchArray(['from' => 'pending', 'to' => 'pending', 'by' => 'Proveedor', 'via' => 'enlace']);
});

it('imprime la guía sin costos desde el enlace del proveedor y desde el panel', function () {
    actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();

    $this->get(route('dispatches.print', $dispatch->id))->assertOk()
        ->assertSee($dispatch->code)->assertSee('VALOR A COBRAR')->assertSee('BSB-544')
        ->assertDontSee('Para IComez')->assertDontSee('Tu costo');

    $token = $dispatch->supplier->dispatch_token;
    auth()->logout();
    $this->get(route('supplier.dispatches.print', [$token, $dispatch->id]))->assertOk()->assertSee('Laura Gómez');
    $this->get(route('supplier.dispatches.print', [str_repeat('z', 64), $dispatch->id]))->assertNotFound();

    $other = SupplierDispatch::factory()->create(['organization_id' => $dispatch->organization_id]);
    $this->get(route('supplier.dispatches.print', [$token, $other->id]))->assertNotFound();
});

it('el proveedor reporta que ya transfirió y IComez confirma con esa observación', function () {
    $admin = actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $service = app(SupplierDispatches::class);
    foreach ([SupplierDispatchStatus::Accepted, SupplierDispatchStatus::Dispatched, SupplierDispatchStatus::Delivered] as $status) {
        $service->transition($dispatch, $status, null);
    }
    auth()->logout();

    Livewire::test(DispatchGuides::class, ['token' => $dispatch->supplier->dispatch_token])
        ->set('tab', 'to_pay')
        ->assertSee('Ya transferí a IComez')
        ->set('selected', [(string) $dispatch->id])
        ->call('reportPayment')
        ->assertSee('observación')
        ->set('paymentNote', 'Nequi ref 778899 del 14/12')
        ->call('reportPayment')
        ->assertSet('tab', 'paid')
        ->assertSee('pago reportado, IComez confirmando');

    $dispatch->refresh();
    expect($dispatch->payment_reported_at)->not->toBeNull()
        ->and($dispatch->settled_at)->toBeNull()
        ->and($dispatch->payment->status)->toBe(PaymentRecordStatus::PendingReview);
    Notification::assertSentTo($admin, SupplierDispatchUpdated::class);

    $service->settle([$dispatch], $admin);
    expect($dispatch->fresh()->settlement_reference)->toBe('Nequi ref 778899 del 14/12')
        ->and($order->fresh()->status)->toBe(OrderStatus::Completed);
});

it('cada persona del proveedor entra con su enlace y ve solo lo suyo', function () {
    actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $supplier = $dispatch->supplier;
    $courier = $supplier->contacts()->create(['name' => 'Juan', 'dispatch_role' => 'courier']);
    $payer = $supplier->contacts()->create(['name' => 'Marta', 'dispatch_role' => 'payments']);
    auth()->logout();

    expect($courier->dispatch_token)->toHaveLength(64)->and($payer->dispatch_token)->not->toBe($courier->dispatch_token);

    Livewire::test(DispatchGuides::class, ['token' => $courier->dispatch_token])
        ->assertSee($dispatch->code)->assertSee('Valor a cobrar')
        ->assertDontSee('Tu costo')->assertDontSee('Para IComez')->assertDontSee('Entregadas por pagar')
        ->assertDontSee('Aceptar (tengo existencia)')
        ->call('move', $dispatch->id, 'accepted')
        ->assertSee('no está disponible')
        ->call('move', $dispatch->id, 'dispatched');

    expect($dispatch->fresh()->status)->toBe(SupplierDispatchStatus::Dispatched)
        ->and(collect($dispatch->fresh()->history)->last()['by'])->toBe('Juan (mensajero)');

    Livewire::test(DispatchGuides::class, ['token' => $payer->dispatch_token])
        ->assertSet('tab', 'to_pay')
        ->assertDontSee('Por despachar')
        ->call('move', $dispatch->id, 'delivered');
    expect($dispatch->fresh()->status)->toBe(SupplierDispatchStatus::Dispatched);

    $courier->update(['dispatch_role' => null]);
    expect($courier->fresh()->dispatch_token)->toBeNull();
});

it('el cliente ve en su seguimiento el avance de lo que despacha el aliado', function () {
    actingAsRole('admin');
    $own = sellableVariant(price: 730_000);
    $variant = selfDispatchingVariant();
    $order = placeOrder([$variant->id => 1, $own->id => 1], ShippingZone::factory()->create(['allows_cash_on_delivery' => true]), PaymentMethod::CashOnDelivery);
    $dispatch = SupplierDispatch::query()->sole();
    app(SupplierDispatches::class)->transition($dispatch, SupplierDispatchStatus::Accepted, null);
    app(SupplierDispatches::class)->transition($dispatch, SupplierDispatchStatus::Dispatched, null);
    app(SupplierDispatches::class)->transition($dispatch, SupplierDispatchStatus::Delivered, null);

    Livewire::test(TrackingStatus::class, ['token' => $order->tracking_token])
        ->assertSee('Tu pedido llega en partes')
        ->assertSee('Entregado')
        ->assertSee($variant->product->name)
        ->assertSee('El resto de tu pedido sigue el avance de arriba')
        ->assertDontSee('Viral Tech');
});

it('marcar «Despachada» directo desde pendiente confirma y despacha el pedido para el cliente', function () {
    actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    auth()->logout();

    Livewire::test(DispatchGuides::class, ['token' => $dispatch->supplier->dispatch_token])
        ->call('move', $dispatch->id, 'dispatched');

    $order->refresh();
    expect($order->logistics_status)->toBe(LogisticsStatus::Dispatched);
});

it('si falta la confirmación de existencias, despachar todo el pedido igual lo confirma y lo despacha', function () {
    actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    SupplierConfirmation::query()->delete();

    app(SupplierDispatches::class)->transition($dispatch, SupplierDispatchStatus::Dispatched, null);

    $order->refresh();
    expect($order->status)->not->toBe(OrderStatus::Pending)
        ->and($order->logistics_status)->toBe(LogisticsStatus::Dispatched)
        ->and($order->trackingStep())->toBe(3);
});

it('el seguimiento del cliente sigue la guía del proveedor aunque la logística no se haya movido', function () {
    actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();

    expect($order->fresh()->trackingStep())->toBe(0);

    $dispatch->forceFill(['status' => SupplierDispatchStatus::Dispatched, 'dispatched_at' => now()])->save();
    expect($order->fresh()->trackingStep())->toBe(3);

    $dispatch->forceFill(['status' => SupplierDispatchStatus::Delivered])->save();
    expect($order->fresh()->trackingStep())->toBe(4);
});

it('el encabezado del seguimiento cuenta en qué va el pedido', function () {
    actingAsRole('admin');
    $order = codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $service = app(SupplierDispatches::class);
    auth()->logout();

    $this->get($order->trackingUrl())->assertSee('¡Recibimos tu pedido!');

    $service->transition($dispatch, SupplierDispatchStatus::Dispatched, null);
    $this->get($order->trackingUrl())->assertSee('¡Tu pedido va en camino!')->assertSee('para pagar al recibirlo')->assertDontSee('¡Recibimos tu pedido!');

    $service->transition($dispatch, SupplierDispatchStatus::Delivered, null);
    $this->get($order->trackingUrl())->assertSee('¡Pedido entregado!');
});

it('al pagar, el proveedor ve «Seleccionar todas» y el total a transferir', function () {
    actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $service = app(SupplierDispatches::class);
    $service->transition($dispatch, SupplierDispatchStatus::Dispatched, null);
    $service->transition($dispatch, SupplierDispatchStatus::Delivered, null);
    auth()->logout();

    Livewire::test(DispatchGuides::class, ['token' => $dispatch->supplier->dispatch_token])
        ->set('tab', 'to_pay')
        ->assertSee('Seleccionar todas')
        ->assertSee('total a transferir')
        ->assertSee('Por transferir en total: $'.number_format($dispatch->fresh()->amountForIcomez(), 0, ',', '.'));
});

it('el encargado crea y asigna el mensajero en la guía y le envía la guía por WhatsApp (D-47)', function () {
    actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $token = $dispatch->supplier->dispatch_token;

    Livewire::test(DispatchGuides::class, ['token' => $token])
        ->assertSee('Sin asignar')
        ->assertSee('Enviar al mensajero')
        ->assertDontSee('Enviar al proveedor')
        ->call('startNewCourier', $dispatch->id)
        ->assertSet('addingCourierFor', $dispatch->id)
        ->set('newCourierName', 'Pedro Moto')
        ->set('newCourierPhone', '310 222 3344')
        ->call('addCourier')
        ->assertHasNoErrors()
        ->assertSee('Enviar al mensajero')
        ->call('courierSent', $dispatch->id);

    $dispatch->refresh()->load('courier');
    $service = app(SupplierDispatches::class);

    expect($dispatch->courier->name)->toBe('Pedro Moto')
        ->and($dispatch->courier->dispatch_role)->toBe('courier')
        ->and($dispatch->courier_sent_at)->not->toBeNull()
        ->and(collect($dispatch->history)->last()['note'])->toBe('Mensajero asignado: Pedro Moto')
        ->and($service->courierWhatsappLink($dispatch))->toContain('573102223344')
        ->and($service->courierMessage($dispatch))->toContain('Hola Pedro Moto', 'VALOR A COBRAR', $dispatch->courier->dispatchLink())
        ->not->toContain('COSTO');
});

it('el mensajero solo ve sus guías y las que no tienen mensajero; no puede reasignar (D-47)', function () {
    actingAsRole('admin');
    $variant = selfDispatchingVariant();
    codOrder($variant);
    codOrder($variant);
    codOrder($variant);
    [$mine, $other, $free] = SupplierDispatch::query()->orderBy('id')->get()->all();
    $supplier = $mine->supplier;
    $juan = $supplier->contacts()->create(['name' => 'Juan', 'whatsapp' => '3001234567', 'dispatch_role' => 'courier']);
    $luis = $supplier->contacts()->create(['name' => 'Luis', 'whatsapp' => '3007654321', 'dispatch_role' => 'courier']);
    $service = app(SupplierDispatches::class);
    $service->assignCourier($mine, $juan->id, null);
    $service->assignCourier($other, $luis->id, null);

    Livewire::test(DispatchGuides::class, ['token' => $juan->dispatch_token])
        ->assertSee($mine->code)->assertSee($free->code)->assertDontSee($other->code)
        ->assertDontSee('Enviar al proveedor')
        ->call('assignCourier', $mine->id, 'c:'.$luis->id)
        ->assertSet('problem', 'Esa guía no está disponible.');

    expect($mine->fresh()->courier_contact_id)->toBe($juan->id);

    $foreign = selfDispatchingVariant()->preferredOffer->supplier->contacts()->create(['name' => 'Ajeno', 'dispatch_role' => 'courier']);
    expect(fn () => $service->assignCourier($mine, $foreign->id, null))->toThrow(OrderRuleException::class, 'Ese mensajero no es de este proveedor.');
});

it('IComez asigna el mensajero desde el panel y ve el WhatsApp al mensajero (D-47)', function () {
    actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();

    Livewire::test(ListSupplierDispatches::class)
        ->assertTableActionHidden('whatsappCourier', $dispatch)
        ->callTableAction('courier', $dispatch, ['new_name' => 'Carlos', 'new_phone' => '3159998877'])
        ->assertHasNoTableActionErrors()
        ->assertTableActionVisible('whatsappCourier', $dispatch->fresh());

    expect($dispatch->fresh()->courier->name)->toBe('Carlos');
});

it('la lista de mensajeros trae los contactos del proveedor y los mensajeros de IComez (D-47)', function () {
    actingAsRole('admin');
    codOrder(selfDispatchingVariant());
    $dispatch = SupplierDispatch::query()->sole();
    $supplier = $dispatch->supplier;
    $contact = $supplier->contacts()->create(['name' => 'Rosa Domicilios', 'whatsapp' => '3011112222']);
    $icomezCourier = User::factory()->create(['organization_id' => $supplier->organization_id, 'name' => 'Mario IComez', 'phone' => '3023334444', 'is_active' => true]);
    $icomezCourier->assignRole('courier');

    $component = Livewire::test(DispatchGuides::class, ['token' => $supplier->dispatch_token])
        ->assertSee('Rosa Domicilios')->assertSee('Mario IComez')->assertSee('Mensajeros de IComez')
        ->call('assignCourier', $dispatch->id, 'u:'.$icomezCourier->id)
        ->assertHasNoErrors();

    $courier = $dispatch->fresh()->courier;
    expect($courier->name)->toBe('Mario IComez')
        ->and($courier->dispatch_role)->toBe('courier')
        ->and($courier->dispatch_token)->not->toBeEmpty()
        ->and(app(SupplierDispatches::class)->courierWhatsappLink($dispatch->fresh()))->toContain('573023334444');

    $component->call('assignCourier', $dispatch->id, 'c:'.$contact->id);
    expect($dispatch->fresh()->courier_contact_id)->toBe($contact->id)
        ->and($contact->fresh()->dispatch_role)->toBe('courier')
        ->and(array_values(SupplierDispatches::courierOptions($supplier)['icomez']))->toBe([]);
});
