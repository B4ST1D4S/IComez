<?php

use App\Domain\Orders\Actions\AddItemsToOrder;
use App\Domain\Orders\Actions\ChangeDeliveryAddress;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\Actions\ChangePaymentMethod;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Sales\BuyerProfile;
use App\Domain\Sales\Cart as CartStore;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Livewire\Store\AddToCart;
use App\Livewire\Store\Cart;
use App\Livewire\Store\DeliveryPicker;
use App\Models\Order;
use App\Models\ShippingZone;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\PaymentOptions;
use App\Support\WhatsApp;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    storefrontOrganization();
});

/** Diligencia el pedido vivo con datos válidos. */
function fillLiveOrder(ShippingZone $zone): Testable
{
    return Livewire::test(Cart::class)
        ->set('zoneId', $zone->id)
        ->set('name', 'Laura Gómez')
        ->set('phone', '300 111 2233')
        ->set('address', 'Calle 5 # 38-25')
        ->set('neighborhood', 'San Fernando')
        ->set('paymentMethod', 'cash_on_delivery')
        ->set('acceptsPolicy', true);
}

it('«Lo quiero» suma el producto y abre el pedido vivo', function () {
    $variant = sellableVariant();

    Livewire::test(Cart::class)
        ->dispatch('cart-add', variantId: $variant->id, buy: true)
        ->assertDispatched('cart-updated', open: true);

    expect(app(CartStore::class)->items())->toBe([$variant->id => 1]);
});

it('desde la ficha, «Lo quiero» abre el pedido en lugar de ir a otra página', function () {
    $variant = sellableVariant();

    Livewire::test(AddToCart::class, ['product' => $variant->product])
        ->call('buyNow')
        ->assertDispatched('cart-updated', open: true)
        ->assertNoRedirect();
});

it('crea el pedido desde la barra, recuerda los datos y deja el pedido abierto', function () {
    $variant = sellableVariant(price: 50_000);
    $zone = ShippingZone::factory()->create(['name' => 'Cali', 'fee' => 6_000]);
    app(CartStore::class)->add($variant->id, 2);

    $component = fillLiveOrder($zone)->call('placeOrder')->assertHasNoErrors();

    $order = Order::query()->sole();
    $component->assertRedirect(route('store.tracking', $order->tracking_token));
    $profile = app(BuyerProfile::class);

    expect($order->total)->toBe(106_000)
        ->and($order->payment_method->value)->toBe('cash_on_delivery')
        ->and($profile->openOrderToken())->toBe($order->tracking_token)
        ->and($profile->get('phone'))->toBe('573001112233')
        ->and($profile->zoneId())->toBe($zone->id)
        ->and(app(CartStore::class)->items())->toBe([]);
});

it('con datos recordados el cliente ve el resumen y pide sin escribir nada', function () {
    $zone = ShippingZone::factory()->create();
    app(BuyerProfile::class)->remember([
        'name' => 'Laura Gómez', 'phone' => '573001112233', 'zoneId' => $zone->id,
        'address' => 'Calle 5 # 38-25', 'consentVersion' => config('icomez.privacy_policy_version'),
    ], onDevice: true);
    app(CartStore::class)->add(sellableVariant()->id);

    Livewire::test(Cart::class)
        ->assertSet('name', 'Laura Gómez')
        ->assertSet('phone', '3001112233')
        ->assertSet('zoneId', $zone->id)
        ->assertSet('acceptsPolicy', true)
        ->assertSee('Cambiar')
        ->call('placeOrder')
        ->assertHasNoErrors();

    expect(Order::query()->count())->toBe(1);
});

it('suma productos al pedido abierto sin cobrar otro envío', function () {
    $first = sellableVariant(price: 40_000);
    $second = sellableVariant(price: 25_000);
    $zone = ShippingZone::factory()->create(['fee' => 6_000]);
    $order = placeOrder([$first->id => 1], $zone);
    app(BuyerProfile::class)->setOpenOrder($order->tracking_token);
    app(CartStore::class)->add($second->id, 2);

    Livewire::test(Cart::class)
        ->assertSee('Sumar a tu pedido')
        ->call('addToOpenOrder')
        ->assertHasNoErrors()
        ->assertRedirect(route('store.tracking', $order->tracking_token));

    $order->refresh();

    expect(Order::query()->count())->toBe(1)
        ->and($order->items()->count())->toBe(2)
        ->and($order->subtotal)->toBe(90_000)
        ->and($order->shipping_fee)->toBe(6_000)
        ->and($order->total)->toBe(96_000)
        ->and($order->statusChanges()->reorder()->latest('id')->first()->note)->toContain('sumó al pedido');
});

it('el envío baja a gratis si al sumar se alcanza el umbral, y nunca sube', function () {
    $variant = sellableVariant(price: 80_000);
    $zone = ShippingZone::factory()->create(['fee' => 6_000, 'free_shipping_from' => 150_000]);
    $order = placeOrder([$variant->id => 1], $zone);

    $order = app(AddItemsToOrder::class)->handle($order, [$variant->id => 1]);

    expect($order->shipping_fee)->toBe(0)->and($order->total)->toBe(160_000);
});

it('no deja sumar a un pedido ya confirmado', function () {
    $user = actingAsRole('admin');
    $variant = sellableVariant();
    $order = placeOrder([$variant->id => 1]);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $user);

    expect(fn () => app(AddItemsToOrder::class)->handle($order->fresh(), [$variant->id => 1]))
        ->toThrow(OrderRuleException::class, 'ya fue confirmado');
});

it('la página de seguimiento deja el pedido abierto para seguir sumando', function () {
    $order = placeOrder([sellableVariant()->id => 1]);

    $this->get(route('store.tracking', $order->tracking_token))
        ->assertOk()
        ->assertSee('¿Olvidaste algo?');

    expect(app(BuyerProfile::class)->openOrderToken())->toBe($order->tracking_token);
});

it('«Entregar en» guarda la zona y la ficha muestra la entrega sin el valor del domicilio (D-52)', function () {
    $variant = sellableVariant(price: 50_000);
    $zone = ShippingZone::factory()->create(['name' => 'Jamundí', 'fee' => 9_000, 'delivery_estimate' => '24 horas']);

    Livewire::test(DeliveryPicker::class)
        ->assertDontSee('$9.000')
        ->call('choose', $zone->id)
        ->assertDispatched('delivery-updated')
        ->assertSee('Jamundí')
        ->assertSee('El valor del domicilio lo ves al confirmar tu pedido.');

    Livewire::test(AddToCart::class, ['product' => $variant->product])
        ->assertSee('Entrega a domicilio en Jamundí')
        ->assertDontSee('$9.000')
        ->assertSee('24 horas');
});

it('el mensaje para terminar por WhatsApp lleva códigos, enlace del producto, envío y total', function () {
    $variant = sellableVariant(price: 13_000);
    $zone = ShippingZone::factory()->create(['name' => 'Cali', 'fee' => 6_000]);
    app(CartStore::class)->add($variant->id, 2);

    $message = WhatsApp::cartMessage(app(CartStore::class)->lines(), $zone);

    expect($message)->toContain('2 × ')
        ->toContain($variant->product->code)
        ->toContain($variant->product->storeUrl())
        ->toContain('Entrega en Cali: $6.000')
        ->toContain('*Total: $32.000*');
});

it('si falta la zona, el aviso aparece junto al botón de deslizar', function () {
    ShippingZone::factory()->count(2)->create();
    app(CartStore::class)->add(sellableVariant()->id);

    Livewire::test(Cart::class)
        ->set('name', 'Laura Gómez')
        ->set('phone', '300 111 2233')
        ->set('address', 'Calle 5 # 38-25')
        ->set('acceptsPolicy', true)
        ->assertSee('Elige la zona para sumar el envío')
        ->call('placeOrder')
        ->assertHasErrors(['zoneId'])
        ->assertSee('Te falta un dato: Elige dónde te entregamos.');

    expect(Order::query()->count())->toBe(0);
});

it('al sumar al pedido abierto se ve a dónde llega y cómo paga, y el cliente puede pasar a contra entrega', function () {
    $zone = ShippingZone::factory()->create(['fee' => 6_000, 'allows_cash_on_delivery' => true]);
    $order = placeOrder([sellableVariant(price: 40_000)->id => 1], $zone);
    app(BuyerProfile::class)->setOpenOrder($order->tracking_token);
    app(CartStore::class)->add(sellableVariant(price: 25_000)->id, 1);

    Livewire::test(Cart::class)
        ->assertSee('Tu pedido '.$order->code)
        ->assertSee('¿Cómo pagas?')
        ->assertSee('Pagas al recibir: efectivo, transferencia o Nequi.')
        ->assertSee('Pronto')
        ->assertSee('Paga a cuotas')
        ->assertSee('Addi, Sistecrédito')
        ->call('changeOpenPayment', 'cash_on_delivery')
        ->assertHasNoErrors();

    expect($order->fresh()->payment_method)->toBe(PaymentMethod::CashOnDelivery)
        ->and($order->statusChanges()->where('note', 'like', '%Cambiado por el cliente%')->exists())->toBeTrue();
});

it('el cliente no puede cambiar el pago de un pedido ya confirmado ni elegir la pasarela', function () {
    $user = actingAsRole('admin');
    $order = placeOrder([sellableVariant()->id => 1]);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $user);

    expect(fn () => app(ChangePaymentMethod::class)->byCustomer($order->fresh(), PaymentMethod::CashOnDelivery))
        ->toThrow(OrderRuleException::class, 'ya fue confirmado');

    Livewire::test(Cart::class)->call('choosePayment', 'gateway')->assertSet('paymentMethod', 'bank_transfer');
});

it('al confirmar, el cliente puede corregir la dirección de su pedido abierto (no la zona)', function () {
    $zone = ShippingZone::factory()->create(['fee' => 6_000]);
    $order = placeOrder([sellableVariant(price: 40_000)->id => 1], $zone);
    app(BuyerProfile::class)->setOpenOrder($order->tracking_token);
    app(CartStore::class)->add(sellableVariant(price: 25_000)->id, 1);

    Livewire::test(Cart::class)
        ->assertSee('Cambiar')
        ->call('editOpenAddress')
        ->assertSet('openAddress', $order->address)
        ->set('openAddress', 'abc')
        ->call('saveOpenAddress')
        ->assertHasErrors(['openAddress' => 'min'])
        ->set('openAddress', 'Carrera 100 # 16-20')
        ->set('openNeighborhood', 'Ciudad Jardín')
        ->set('openAddressDetails', 'Torre 2, apto 501')
        ->call('saveOpenAddress')
        ->assertHasNoErrors()
        ->assertSet('editingOpenAddress', false)
        ->assertSee('Carrera 100 # 16-20');

    $fresh = $order->fresh();
    expect($fresh->address)->toBe('Carrera 100 # 16-20')
        ->and($fresh->neighborhood)->toBe('Ciudad Jardín')
        ->and($fresh->address_details)->toBe('Torre 2, apto 501')
        ->and($fresh->shipping_zone_id)->toBe($zone->id)
        ->and($fresh->shipping_fee)->toBe($order->shipping_fee)
        ->and($order->statusChanges()->where('note', 'like', '%Dirección cambiada por el cliente%')->exists())->toBeTrue();
});

it('el cliente no puede cambiar la dirección de un pedido ya confirmado', function () {
    $user = actingAsRole('admin');
    $order = placeOrder([sellableVariant()->id => 1]);
    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $user);

    expect(fn () => app(ChangeDeliveryAddress::class)->byCustomer($order->fresh(), 'Calle 9 # 1-1', null, null))
        ->toThrow(OrderRuleException::class, 'ya fue confirmado');
    expect($order->fresh()->address)->toBe($order->address);
});

it('el administrador decide qué medios de pago se ven; un medio oculto no se puede usar', function () {
    $organization = app(CurrentOrganization::class)->getOrFail();
    $organization->forceFill(['payment_options' => ['bank_transfer' => 'hidden', 'cash_on_delivery' => 'active', 'gateway' => 'hidden', 'installments' => 'soon', 'installments_providers' => 'Addi']])->save();
    ShippingZone::factory()->create(['allows_cash_on_delivery' => true]);
    app(CartStore::class)->add(sellableVariant(price: 25_000)->id, 1);

    $cart = Livewire::test(Cart::class)
        ->assertDontSee('Transferencia o Nequi')
        ->assertDontSee('Pago en línea')
        ->assertSee('Paga a cuotas')
        ->assertSee('Addi: compra hoy')
        ->assertSet('paymentMethod', 'cash_on_delivery');

    // Forzar la transferencia oculta no cambia nada.
    $cart->call('choosePayment', 'bank_transfer')->assertSet('paymentMethod', 'cash_on_delivery');

    expect(PaymentOptions::hasActiveMethod(['bank_transfer' => 'hidden', 'cash_on_delivery' => 'hidden']))->toBeFalse();
});

it('el rayo avisa al cliente con sesión de sus pedidos en curso y lo lleva al seguimiento', function () {
    $user = User::factory()->create();
    $inProgress = Order::factory()->status(OrderStatus::Confirmed)->create(['user_id' => $user->id]);
    $delivered = Order::factory()->status(OrderStatus::Completed)->create(['user_id' => $user->id]);
    $someoneElse = Order::factory()->status(OrderStatus::Pending)->create();

    Livewire::actingAs($user)->test(Cart::class)
        ->assertSee('Tus pedidos')
        ->assertSee('Pedido en curso')
        ->assertSee($inProgress->code)
        ->assertSee($inProgress->trackingUrl(), false)
        ->assertSee('Confirmado')
        ->assertSee('Historial de compras')
        ->assertDontSee($delivered->code)
        ->assertDontSee($someoneElse->code);

    auth()->logout();

    Livewire::test(Cart::class)
        ->assertDontSee('Pedido en curso')
        ->assertDontSee($inProgress->code);
});

it('el rayo muestra los pedidos en curso hechos o abiertos en el dispositivo aunque sean sin cuenta', function () {
    $order = Order::factory()->status(OrderStatus::Confirmed)->create();
    (new RolesAndPermissionsSeeder)->run();
    $staff = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->get()?->id]);
    $staff->assignRole('admin');

    // El personal abre enlaces de clientes desde el panel: no se guardan en su rayo.
    $this->actingAs($staff)->get($order->trackingUrl())->assertOk();
    expect(app(BuyerProfile::class)->recentOrderTokens())->toBe([]);
    auth()->logout();

    // El cliente abre su enlace de seguimiento: queda en el rayo mientras siga en curso.
    $this->get($order->trackingUrl())->assertOk()->assertCookie(BuyerProfile::ORDERS_COOKIE);

    Livewire::test(Cart::class)
        ->assertSee('Pedido en curso')
        ->assertSee($order->code);
});
