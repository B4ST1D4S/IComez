<?php

use App\Domain\Deliveries\Actions\AssignCourier;
use App\Domain\Deliveries\Actions\AuthorizeUnpaidDelivery;
use App\Domain\Deliveries\Actions\CompleteDelivery;
use App\Domain\Deliveries\Actions\RecordCourierPosition;
use App\Domain\Deliveries\Actions\ReportDeliveryIssue;
use App\Domain\Deliveries\Actions\ShareDeliveryDestination;
use App\Domain\Deliveries\Actions\StartDelivery;
use App\Domain\Deliveries\Coordinates;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\Actions\ChangePaymentMethod;
use App\Domain\Orders\Actions\RegisterPayment;
use App\Domain\Orders\Actions\ReviewPayment;
use App\Domain\Orders\OrderRuleException;
use App\Enums\DeliveryStatus;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Livewire\Store\CourierDeliveries;
use App\Livewire\Store\TrackingStatus;
use App\Models\Delivery;
use App\Models\DeliveryPosition;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\CurrentOrganization;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Mensajero (rol de portal) de la organización activa. */
function courier(string $name = 'Carlos Mensajero'): User
{
    $user = User::factory()->create(['name' => $name, 'organization_id' => app(CurrentOrganization::class)->getOrFail()->id]);
    $user->assignRole('courier');

    return $user;
}

/** Pedido confirmado listo para asignar, con el administrador autenticado. */
function confirmedOrder(PaymentMethod $method = PaymentMethod::BankTransfer): Order
{
    $admin = auth()->user();
    $order = placeOrder([sellableVariant(price: 50_000)->id => 1], method: $method);

    return app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $admin);
}

/** Firma PNG real (como la que exporta el lienzo del celular). */
function signaturePng(): string
{
    $image = imagecreatetruecolor(300, 120);
    imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
    imageline($image, 10, 100, 290, 20, imagecolorallocate($image, 0, 0, 0));
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

beforeEach(function () {
    $this->admin = actingAsRole('admin');
});

it('asigna el mensajero y él ve la entrega en su portal sin precios ni costos', function () {
    $courier = courier();
    $order = confirmedOrder(PaymentMethod::CashOnDelivery);

    $delivery = app(AssignCourier::class)->handle($order, $courier, $this->admin);

    expect($delivery->status)->toBe(DeliveryStatus::Assigned)
        ->and($order->statusChanges()->reorder()->latest('id')->first()->note)->toBe('Mensajero asignado: Carlos Mensajero');

    $this->actingAs($courier);
    Livewire::test(CourierDeliveries::class)
        ->assertSee($order->code)
        ->assertSee('Calle 5 # 38-25')
        ->assertSee('cobra $58.000 al entregar')
        ->assertDontSee('$70.000')
        ->assertSee('Salir a entregar');
});

it('no asigna mensajeros a pedidos sin confirmar ni a usuarios que no son mensajeros', function () {
    $order = placeOrder([sellableVariant()->id => 1]);

    expect(fn () => app(AssignCourier::class)->handle($order, courier(), $this->admin))->toThrow(OrderRuleException::class, 'confirmados')
        ->and(fn () => app(AssignCourier::class)->handle(confirmedOrder(), $this->admin, $this->admin))->toThrow(OrderRuleException::class, 'mensajero activo');
});

it('al salir con ubicación el pedido pasa a «En reparto» y el avance se mide por distancia', function () {
    $courier = courier();
    $order = confirmedOrder();
    $delivery = app(AssignCourier::class)->handle($order, $courier, $this->admin);

    // El cliente comparte su ubicación: ~4 km al norte del punto de salida.
    app(ShareDeliveryDestination::class)->handle($order, new Coordinates(3.4880, -76.5320, 15));
    $delivery = app(StartDelivery::class)->handle($delivery, $courier, 30, true, new Coordinates(3.4520, -76.5320, 10));

    expect($delivery->status)->toBe(DeliveryStatus::OnRoute)
        ->and($delivery->origin_lat)->toBe('3.452000')
        ->and($order->fresh()->logistics_status)->toBe(LogisticsStatus::OutForDelivery)
        ->and($order->fresh()->status)->toBe(OrderStatus::InProgress);

    $this->travel(15)->seconds();
    $progress = app(RecordCourierPosition::class)->handle($delivery, $courier, new Coordinates(3.4700, -76.5320, 12));
    expect($progress)->toBe(50);

    // Una lectura que retrocede no baja el avance.
    $this->travel(15)->seconds();
    expect(app(RecordCourierPosition::class)->handle($delivery, $courier, new Coordinates(3.4600, -76.5320, 12)))->toBe(50)
        ->and(DeliveryPosition::query()->count())->toBe(2);
});

it('sin ubicación el avance se calcula por el tiempo que estimó el mensajero', function () {
    $courier = courier();
    $delivery = app(AssignCourier::class)->handle(confirmedOrder(), $courier, $this->admin);
    $delivery = app(StartDelivery::class)->handle($delivery, $courier, 60, false);

    $this->travel(30)->minutes();
    expect($delivery->fresh()->currentProgress())->toBe(50);

    $this->travel(2)->hours();
    expect($delivery->fresh()->currentProgress())->toBe(95);

    // Sin autorización no se guarda ninguna posición.
    app(RecordCourierPosition::class)->handle($delivery, $courier, new Coordinates(3.45, -76.53, 10));
    expect(DeliveryPosition::query()->count())->toBe(0);
});

it('un mensajero no ve ni mueve entregas de otro', function () {
    $mine = courier('Ana');
    $other = courier('Beto');
    $delivery = app(AssignCourier::class)->handle(confirmedOrder(), $mine, $this->admin);

    expect(fn () => app(StartDelivery::class)->handle($delivery, $other, 30, false))->toThrow(OrderRuleException::class, 'no está asignada a ti');

    $this->actingAs($other);
    Livewire::test(CourierDeliveries::class)->assertSee('No tienes entregas pendientes')
        ->call('start', $delivery->id, 30, false)
        ->assertStatus(404);
});

it('entregar exige foto y firma, las guarda en privado y cierra la logística', function () {
    Storage::fake(Delivery::PROOF_DISK);
    $courier = courier();
    $order = confirmedOrder();
    $delivery = app(StartDelivery::class)->handle(app(AssignCourier::class)->handle($order, $courier, $this->admin), $courier, 30, false);

    expect(fn () => app(CompleteDelivery::class)->handle($delivery, $courier, 'Laura Gómez', UploadedFile::fake()->image('entrega.jpg'), ''))
        ->toThrow(OrderRuleException::class, 'firma');

    $this->actingAs($courier);
    Livewire::test(CourierDeliveries::class)
        ->assertSee('Pago pendiente')
        ->call('openProof', $delivery->id)
        ->assertSet('recipientName', 'Laura Gómez')
        ->assertSee('La tienda no ha registrado el pago')
        ->set('photo', UploadedFile::fake()->image('entrega.jpg', 800, 600))
        ->call('complete', 'data:image/png;base64,'.base64_encode(signaturePng()))
        ->assertHasErrors('delivery')
        ->assertSee('Sin pago no se entrega')
        ->assertDontSee('No pagó (autorizado)')
        // Hallazgo de seguridad: aunque el navegador envíe «No pagó», sin autorización registrada no entrega.
        ->set('paymentChoice', 'unpaid')
        ->call('complete', 'data:image/png;base64,'.base64_encode(signaturePng()))
        ->assertHasErrors('delivery');

    expect($delivery->fresh()->status)->not->toBe(DeliveryStatus::Delivered);
    expect(fn () => app(CompleteDelivery::class)->handle($delivery->fresh(), $courier, 'Laura Gómez', UploadedFile::fake()->image('entrega.jpg'), signaturePng(), deliverWithoutPayment: true))
        ->toThrow(OrderRuleException::class, 'no ha autorizado');

    // El mensajero no puede autorizarse; el personal con permiso de aprobar pagos sí, con motivo.
    expect(fn () => app(AuthorizeUnpaidDelivery::class)->handle($delivery->fresh(), $courier, 'Crédito acordado'))
        ->toThrow(OrderRuleException::class, 'permiso');
    app(AuthorizeUnpaidDelivery::class)->handle($delivery->fresh(), $this->admin, 'Crédito a 8 días acordado');

    Livewire::test(CourierDeliveries::class)
        ->call('openProof', $delivery->id)
        ->assertSee('No pagó (autorizado)')
        ->set('photo', UploadedFile::fake()->image('entrega.jpg', 800, 600))
        ->set('paymentChoice', 'unpaid')
        ->call('complete', 'data:image/png;base64,'.base64_encode(signaturePng()))
        ->assertHasNoErrors()
        ->assertSee('Entregadas hoy');

    $delivery->refresh();
    expect($delivery->status)->toBe(DeliveryStatus::Delivered)
        ->and($delivery->recipient_name)->toBe('Laura Gómez')
        ->and($delivery->currentProgress())->toBe(100)
        ->and($order->fresh()->logistics_status)->toBe(LogisticsStatus::Delivered);

    Storage::disk(Delivery::PROOF_DISK)->assertExists([(string) $delivery->photo_path, (string) $delivery->signature_path]);
    expect($order->statusChanges()->reorder()->latest('id')->value('note'))->toContain('SIN PAGO (autorizado por la tienda)');
});

it('si el cliente le paga en efectivo al mensajero, queda como pago por verificar', function () {
    Storage::fake(Delivery::PROOF_DISK);
    $courier = courier();
    $order = confirmedOrder();
    $delivery = app(StartDelivery::class)->handle(app(AssignCourier::class)->handle($order, $courier, $this->admin), $courier, 30, false);

    $this->actingAs($courier);
    Livewire::test(CourierDeliveries::class)
        ->call('openProof', $delivery->id)
        ->set('paymentChoice', 'cash')
        ->set('collectedAmount', '50.000')
        ->set('photo', UploadedFile::fake()->image('entrega.jpg', 800, 600))
        ->call('complete', 'data:image/png;base64,'.base64_encode(signaturePng()))
        ->assertHasNoErrors();

    $payment = $order->payments()->sole();
    expect($payment->method)->toBe(PaymentMethod::Cash)
        ->and($payment->amount)->toBe(50_000)
        ->and($payment->status)->toBe(PaymentRecordStatus::PendingReview);
});

it('al mensajero se le dice si el pedido es contra entrega o ya está pagado', function () {
    $courier = courier();
    app(AssignCourier::class)->handle(confirmedOrder(PaymentMethod::CashOnDelivery), $courier, $this->admin);

    $this->actingAs($courier);
    Livewire::test(CourierDeliveries::class)->assertSee('Contra entrega · cobra $')
        ->assertSeeHtml('wire:poll.10s')->assertSeeHtml('x-on:visibilitychange.document');
});

it('una novedad deja el pedido en incidencia y el mensajero puede retomar la ruta', function () {
    $courier = courier();
    $order = confirmedOrder();
    $delivery = app(StartDelivery::class)->handle(app(AssignCourier::class)->handle($order, $courier, $this->admin), $courier, 30, false);

    app(ReportDeliveryIssue::class)->handle($delivery, $courier, 'El cliente no está');
    expect($order->fresh()->logistics_status)->toBe(LogisticsStatus::Incident);

    $delivery = app(StartDelivery::class)->handle($delivery->fresh(), $courier, 15, false);
    expect($delivery->status)->toBe(DeliveryStatus::OnRoute)
        ->and($order->fresh()->logistics_status)->toBe(LogisticsStatus::OutForDelivery);
});

it('el cliente ve el porcentaje del recorrido, nunca las coordenadas del mensajero', function () {
    $courier = courier('Carlos Ruiz');
    $order = confirmedOrder();
    $delivery = app(AssignCourier::class)->handle($order, $courier, $this->admin);

    Livewire::test(TrackingStatus::class, ['token' => $order->tracking_token])
        ->assertSee('Carlos será quien te entregue')
        ->call('shareLocation', ['lat' => 3.488, 'lng' => -76.532, 'accuracy' => 20])
        ->assertSet('locationShared', true);

    app(StartDelivery::class)->handle($delivery, $courier, 30, true, new Coordinates(3.4520, -76.5320, 10));

    Livewire::test(TrackingStatus::class, ['token' => $order->tracking_token])
        ->assertSee('Carlos lleva tu pedido')
        ->assertSee('del recorrido')
        ->assertSeeHtml('wire:poll.10s.visible')
        ->assertDontSee('3.452')
        ->assertDontSee('-76.532');
});

it('desde el panel se asigna el mensajero con un botón', function () {
    $courier = courier();
    $order = confirmedOrder();

    Livewire::test(ViewOrder::class, ['record' => $order->getRouteKey()])
        ->callAction('assignCourier', ['courier_id' => $courier->id])
        ->assertHasNoFormErrors();

    expect($order->fresh()->delivery?->courier_id)->toBe($courier->id);
});

it('el portal de mensajeros es solo para mensajeros y ellos no entran al panel', function () {
    $courier = courier();

    $this->actingAs($courier)->get(route('store.courier-portal'))->assertOk()->assertSee('Mis entregas');
    $this->actingAs($courier)->get('/admin')->assertForbidden();

    $customer = User::factory()->create(['organization_id' => $courier->organization_id]);
    $customer->assignRole('customer');
    $this->actingAs($customer)->get(route('store.courier-portal'))->assertRedirect();
});

it('el recorrido se borra a los días configurados', function () {
    $courier = courier();
    $delivery = app(StartDelivery::class)->handle(app(AssignCourier::class)->handle(confirmedOrder(), $courier, $this->admin), $courier, 30, true, new Coordinates(3.45, -76.53, 10));
    $this->travel(15)->seconds();
    app(RecordCourierPosition::class)->handle($delivery, $courier, new Coordinates(3.46, -76.53, 10));

    $this->travel(16)->days();
    $this->artisan('model:prune', ['--model' => [DeliveryPosition::class]])->assertSuccessful();

    expect(DeliveryPosition::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('si el cliente pagó por transferencia, el mensajero sube la foto del comprobante', function () {
    Storage::fake(Delivery::PROOF_DISK);
    $courier = courier();
    $order = confirmedOrder();
    $delivery = app(StartDelivery::class)->handle(app(AssignCourier::class)->handle($order, $courier, $this->admin), $courier, 30, false);

    $this->actingAs($courier);
    $portal = Livewire::test(CourierDeliveries::class)
        ->call('openProof', $delivery->id)
        ->set('paymentChoice', 'bank_transfer')
        ->assertSee('Foto del comprobante')
        ->set('photo', UploadedFile::fake()->image('entrega.jpg', 800, 600))
        ->call('complete', 'data:image/png;base64,'.base64_encode(signaturePng()))
        ->assertHasErrors('paymentProof');

    $portal->set('paymentProof', UploadedFile::fake()->image('comprobante.jpg'))
        ->call('complete', 'data:image/png;base64,'.base64_encode(signaturePng()))
        ->assertHasNoErrors();

    $payment = $order->payments()->sole();
    expect($payment->method)->toBe(PaymentMethod::BankTransfer)
        ->and($payment->source)->toBe('courier')
        ->and($payment->status)->toBe(PaymentRecordStatus::PendingReview);
    Storage::disk(Payment::EVIDENCE_DISK)->assertExists((string) $payment->evidence_path);
});

it('el mensajero solo entrega sin cobrar cuando la tienda aprobó el pago', function () {
    Storage::fake(Delivery::PROOF_DISK);
    $courier = courier();
    $order = confirmedOrder();
    $payment = app(RegisterPayment::class)->handle($order->fresh(), PaymentMethod::BankTransfer, $order->total, $this->admin, 'TRX-7');
    $delivery = app(StartDelivery::class)->handle(app(AssignCourier::class)->handle($order->fresh(), $courier, $this->admin), $courier, 30, false);

    $this->actingAs($courier);
    $portal = Livewire::test(CourierDeliveries::class)
        ->assertSee('Pago por aprobar')
        ->call('openProof', $delivery->id)
        ->assertDontSee('¿Cómo te pagó el cliente?')
        ->set('photo', UploadedFile::fake()->image('entrega.jpg', 800, 600))
        ->call('complete', 'data:image/png;base64,'.base64_encode(signaturePng()))
        ->assertHasErrors('delivery');

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::OnRoute);

    app(ReviewPayment::class)->handle($payment, true, $this->admin);

    $portal->call('$refresh')
        ->assertSee('Pagado · no cobres nada')
        ->call('complete', 'data:image/png;base64,'.base64_encode(signaturePng()))
        ->assertHasNoErrors();

    expect($order->payments()->count())->toBe(1)
        ->and($delivery->fresh()->status)->toBe(DeliveryStatus::Delivered);
});

it('no deja registrar dos veces el mismo pago ni el contra entrega antes de entregar', function () {
    $order = confirmedOrder();
    app(RegisterPayment::class)->handle($order->fresh(), PaymentMethod::BankTransfer, $order->total, $this->admin, 'TRX-1');

    expect(fn () => app(RegisterPayment::class)->handle($order->fresh(), PaymentMethod::BankTransfer, $order->total, $this->admin, 'TRX-1'))
        ->toThrow(OrderRuleException::class, 'por aprobar');

    $other = confirmedOrder(PaymentMethod::CashOnDelivery);
    expect(fn () => app(RegisterPayment::class)->handle($other, PaymentMethod::CashOnDelivery, $other->total, $this->admin))
        ->toThrow(OrderRuleException::class, 'se cobra al entregar');
});

it('el equipo puede pasar un pedido a contra entrega y el mensajero lo ve para cobrar', function () {
    $courier = courier();
    $order = confirmedOrder();
    app(ChangePaymentMethod::class)->handle($order, PaymentMethod::CashOnDelivery, $this->admin, 'El cliente prefiere pagar al recibir');
    app(AssignCourier::class)->handle($order->fresh(), $courier, $this->admin);

    expect($order->fresh()->payment_method)->toBe(PaymentMethod::CashOnDelivery)
        ->and($order->statusChanges()->where('note', 'like', '%Contra entrega%')->exists())->toBeTrue();

    $this->actingAs($courier);
    Livewire::test(CourierDeliveries::class)->assertSee('Contra entrega · cobra $58.000 al entregar');
});

it('el efectivo que cobra el mensajero se ve en el pedido como «por recibir del mensajero» hasta aprobarlo', function () {
    $payment = new Payment;
    $payment->forceFill(['method' => PaymentMethod::Cash, 'source' => 'courier', 'status' => PaymentRecordStatus::PendingReview]);
    expect($payment->isCashHeldByCourier())->toBeTrue();

    $payment->status = PaymentRecordStatus::Approved;
    expect($payment->isCashHeldByCourier())->toBeFalse();

    $transfer = (new Payment)->forceFill(['method' => PaymentMethod::BankTransfer, 'source' => 'courier', 'status' => PaymentRecordStatus::PendingReview]);
    expect($transfer->isCashHeldByCourier())->toBeFalse();
});
