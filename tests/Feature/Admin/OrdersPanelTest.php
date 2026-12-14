<?php

use App\Domain\Orders\Actions\ChangeLogisticsStatus;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\Actions\RegisterPayment;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\ShippingZones\Pages\ManageShippingZones;
use App\Models\Payment;
use App\Models\ShippingZone;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

it('el administrador abre pedidos, clientes y zonas de envío', function () {
    $user = actingAsRole('admin');
    $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $user->save();
    $order = placeOrder([sellableVariant()->id => 1]);

    $this->get('/admin/pedidos')->assertOk()->assertSee($order->code);
    $this->get("/admin/pedidos/{$order->id}")->assertOk()->assertSee('Laura Gómez');
    $this->get('/admin/clientes')->assertOk();
    $this->get('/admin/zonas-de-envio')->assertOk();
    $this->get('/admin/usuarios')->assertOk()->assertSee($user->email);
    $this->get('/admin/solicitudes-vendedores')->assertOk();
});

it('atención al cliente ve pedidos sin costos y no administra zonas', function () {
    $user = actingAsRole('customer_service');
    $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $user->save();
    $order = placeOrder([sellableVariant()->id => 1]);

    $this->get("/admin/pedidos/{$order->id}")->assertOk()->assertDontSee('Costo u.');
    $this->get('/admin/zonas-de-envio')->assertForbidden();
});

it('inventario no puede ver pedidos', function () {
    $user = actingAsRole('inventory');
    $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $user->save();

    $this->get('/admin/pedidos')->assertForbidden();
});

it('confirma el pedido y registra un pago desde el panel', function () {
    actingAsRole('admin');
    $order = placeOrder([sellableVariant(price: 100_000)->id => 1]);

    Livewire::test(ViewOrder::class, ['record' => $order->id])
        ->callAction('confirm')
        ->assertHasNoActionErrors()
        ->callAction('registerPayment', ['method' => 'cash', 'amount' => '108.000', 'reference' => 'Pago en efectivo en tienda'])
        ->assertHasNoActionErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed)
        ->and(Payment::query()->sole()->amount)->toBe(108_000);
});

it('aprueba un pago desde la tabla de pagos y el pedido queda pagado', function () {
    $user = actingAsRole('admin');
    $order = placeOrder([sellableVariant(price: 100_000)->id => 1]);
    $payment = app(RegisterPayment::class)
        ->handle($order, PaymentMethod::BankTransfer, $order->total, $user, 'TRX-1');

    Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $order, 'pageClass' => ViewOrder::class])
        ->callTableAction('approve', $payment)
        ->assertHasNoTableActionErrors();

    expect($order->fresh()->payment_status)->toBe(PaymentStatus::Paid);
});

it('crea y activa una zona de envío con su tarifa', function () {
    actingAsRole('logistics');

    Livewire::test(ManageShippingZones::class)
        ->callAction('create', ['name' => 'Jamundí', 'fee' => '12.000', 'delivery_estimate' => '24 horas', 'allows_cash_on_delivery' => true, 'is_active' => true])
        ->assertHasNoActionErrors();

    $zone = ShippingZone::query()->sole();
    expect($zone->fee)->toBe(12_000)->and($zone->is_active)->toBeTrue();
});

it('las zonas de envío se editan en la tabla, como una hoja de cálculo', function () {
    actingAsRole('logistics');
    $zone = ShippingZone::factory()->create(['name' => 'Villagorgona', 'fee' => 0, 'allows_cash_on_delivery' => true]);

    Livewire::test(ManageShippingZones::class)
        ->call('updateTableColumnState', 'fee', (string) $zone->id, '25000')
        ->call('updateTableColumnState', 'free_shipping_from', (string) $zone->id, '')
        ->call('updateTableColumnState', 'allows_cash_on_delivery', (string) $zone->id, false);

    $zone->refresh();
    expect($zone->fee)->toBe(25_000)
        ->and($zone->free_shipping_from)->toBeNull()
        ->and($zone->allows_cash_on_delivery)->toBeFalse();

    Livewire::test(ManageShippingZones::class)->call('updateTableColumnState', 'fee', (string) $zone->id, '-5');
    expect($zone->fresh()->fee)->toBe(25_000);
});

it('quien no gestiona envíos no edita zonas desde la tabla', function () {
    actingAsRole('logistics');
    $zone = ShippingZone::factory()->create(['fee' => 12_000]);
    auth()->user()->roles()->detach();
    auth()->user()->givePermissionTo('orders.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    rescue(fn () => Livewire::test(ManageShippingZones::class)->call('updateTableColumnState', 'fee', (string) $zone->id, '1'), report: false);
    expect($zone->fresh()->fee)->toBe(12_000);
});

it('logística ofrece primero el paso siguiente y no deja despachar sin guía ni mensajero', function () {
    $user = actingAsRole('admin');
    $order = placeOrder([sellableVariant()->id => 1]);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $user);
    app(ChangeLogisticsStatus::class)->handle($order->fresh(), LogisticsStatus::Preparing, $user);

    Livewire::test(ViewOrder::class, ['record' => $order->id])
        ->mountAction('logistics')
        ->assertActionDataSet(['status' => null])
        ->setActionData(['status' => LogisticsStatus::Dispatched->value])
        ->callMountedAction()
        ->assertHasActionErrors(['status']);

    expect($order->fresh()->logistics_status)->toBe(LogisticsStatus::Preparing);

    withGuide($order->fresh());

    Livewire::test(ViewOrder::class, ['record' => $order->id])
        ->mountAction('logistics')
        ->assertActionDataSet(['status' => LogisticsStatus::Dispatched->value])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect($order->fresh()->logistics_status)->toBe(LogisticsStatus::Dispatched);
});
