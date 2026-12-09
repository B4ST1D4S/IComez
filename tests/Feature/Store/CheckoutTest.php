<?php

use App\Domain\Orders\CheckoutData;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Sales\Cart as CartStore;
use App\Enums\AvailabilityStatus;
use App\Enums\FulfillmentSource;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Livewire\Store\Checkout;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ShippingZone;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    storefrontOrganization();
});

/** @return array<string, mixed> */
function checkoutForm(ShippingZone $zone, array $overrides = []): array
{
    return array_merge([
        'name' => 'Laura Gómez',
        'phone' => '300 111 2233',
        'email' => 'Laura@Example.com',
        'zoneId' => $zone->id,
        'address' => 'Calle 5 # 38-25',
        'neighborhood' => 'San Fernando',
        'paymentMethod' => 'bank_transfer',
        'acceptsPolicy' => true,
    ], $overrides);
}

function fillCheckout(ShippingZone $zone, array $overrides = []): Testable
{
    $component = Livewire::test(Checkout::class);

    foreach (checkoutForm($zone, $overrides) as $field => $value) {
        $component->set($field, $value);
    }

    return $component;
}

it('crea el pedido pendiente sin pago, con cliente, totales e historial, y vacía el carrito', function () {
    $variant = sellableVariant(price: 119_000);
    $zone = ShippingZone::factory()->create(['name' => 'Cali', 'fee' => 8_000]);
    app(CartStore::class)->add($variant->id, 2);

    $component = fillCheckout($zone)->call('placeOrder')->assertHasNoErrors();

    $order = Order::query()->with(['items', 'customer', 'statusChanges'])->sole();
    $component->assertRedirect(route('store.tracking', $order->tracking_token));

    expect($order->code)->toBe('PED-'.now('America/Bogota')->year.'-000001')
        ->and($order->status)->toBe(OrderStatus::Pending)
        ->and($order->payment_status)->toBe(PaymentStatus::Unpaid)
        ->and($order->logistics_status)->toBe(LogisticsStatus::PendingDispatch)
        ->and($order->subtotal)->toBe(238_000)
        ->and($order->shipping_fee)->toBe(8_000)
        ->and($order->total)->toBe(246_000)
        ->and($order->tax_total)->toBe(38_000)
        ->and($order->customer_phone)->toBe('573001112233')
        ->and($order->customer_email)->toBe('laura@example.com')
        ->and($order->data_consent_version)->toBe(config('icomez.privacy_policy_version'))
        ->and($order->customer->code)->toBe('CLI-000001')
        ->and($order->items->sole()->unit_price)->toBe(119_000)
        ->and($order->items->sole()->fulfillment_source)->toBe(FulfillmentSource::Supplier)
        ->and($order->statusChanges)->toHaveCount(1)
        ->and(app(CartStore::class)->items())->toBe([]);
});

it('reserva el stock propio cuando alcanza y si no, despacha desde el proveedor', function () {
    $withStock = sellableVariant(ownStock: 3);
    $withoutStock = sellableVariant(ownStock: 1);

    $order = placeOrder([$withStock->id => 2, $withoutStock->id => 2]);
    $items = $order->items()->get()->keyBy('product_variant_id');

    expect($items[$withStock->id]->fulfillment_source)->toBe(FulfillmentSource::OwnStock)
        ->and($items[$withoutStock->id]->fulfillment_source)->toBe(FulfillmentSource::Supplier)
        ->and($withStock->fresh()->reserved_stock)->toBe(2)
        ->and($withoutStock->fresh()->reserved_stock)->toBe(0);
});

it('aplica envío gratis desde el subtotal configurado', function () {
    $variant = sellableVariant(price: 150_000);
    $zone = ShippingZone::factory()->create(['fee' => 8_000, 'free_shipping_from' => 150_000]);

    $order = placeOrder([$variant->id => 1], $zone);

    expect($order->shipping_fee)->toBe(0)->and($order->total)->toBe(150_000);
});

it('reutiliza el cliente por celular sin sobrescribir su nombre', function () {
    $variant = sellableVariant();
    Customer::factory()->create(['phone' => '573001112233', 'name' => 'Laura G.']);

    placeOrder([$variant->id => 1]);

    expect(Customer::query()->count())->toBe(1)
        ->and(Customer::query()->sole()->name)->toBe('Laura G.');
});

it('exige autorización de datos, celular válido y zona activa', function () {
    $variant = sellableVariant();
    $zone = ShippingZone::factory()->create();
    $inactive = ShippingZone::factory()->inactive()->create();
    app(CartStore::class)->add($variant->id);

    fillCheckout($zone, ['acceptsPolicy' => false, 'phone' => '12345'])
        ->call('placeOrder')
        ->assertHasErrors(['acceptsPolicy', 'phone']);

    fillCheckout($zone, ['zoneId' => $inactive->id])
        ->call('placeOrder')
        ->assertHasErrors(['zoneId']);

    expect(Order::query()->count())->toBe(0);
});

it('rechaza el pedido si el producto se agotó mientras compraba', function () {
    $variant = sellableVariant();
    $zone = ShippingZone::factory()->create();
    app(CartStore::class)->add($variant->id);
    $variant->offers()->update(['availability_status' => AvailabilityStatus::OutOfStock]);

    fillCheckout($zone)->call('placeOrder')->assertHasErrors('order');

    expect(Order::query()->count())->toBe(0);
});

it('no permite contra entrega en zonas que no lo aceptan', function () {
    $variant = sellableVariant();
    $zone = ShippingZone::factory()->create(['allows_cash_on_delivery' => false]);

    placeOrder([$variant->id => 1], $zone, PaymentMethod::CashOnDelivery);
})->throws(OrderRuleException::class, 'contra entrega');

it('ignora envíos de bots que llenan el campo trampa', function () {
    $variant = sellableVariant();
    $zone = ShippingZone::factory()->create();
    app(CartStore::class)->add($variant->id);

    fillCheckout($zone, ['website' => 'http://spam.example'])->call('placeOrder')->assertHasErrors('website');

    expect(Order::query()->count())->toBe(0);
});

it('limita la cantidad de pedidos seguidos desde la misma IP', function () {
    $zone = ShippingZone::factory()->create();

    foreach (range(1, 5) as $attempt) {
        app(CartStore::class)->add(sellableVariant()->id);
        fillCheckout($zone)->call('placeOrder')->assertHasNoErrors();
    }

    app(CartStore::class)->add(sellableVariant()->id);
    fillCheckout($zone)->call('placeOrder')->assertHasErrors('order');

    expect(Order::query()->count())->toBe(5);
});

it('la página de seguimiento requiere el token y no muestra costos', function () {
    $order = placeOrder([sellableVariant()->id => 1]);

    $this->get(route('store.tracking', $order->tracking_token))
        ->assertOk()
        ->assertSee($order->code)
        ->assertSee('Calle 5 # 38-25')
        ->assertDontSee('70.000');

    $this->get(route('store.tracking', str_repeat('a', 48)))->assertNotFound();
    $this->get(route('store.tracking', 'corto'))->assertNotFound();
});

it('normaliza celulares colombianos', function (string $input, ?string $expected) {
    expect(CheckoutData::normalizePhone($input))->toBe($expected);
})->with([
    ['300 111 2233', '573001112233'],
    ['+57 300-111-2233', '573001112233'],
    ['573001112233', '573001112233'],
    ['6021234567', null],
    ['30011122', null],
]);
