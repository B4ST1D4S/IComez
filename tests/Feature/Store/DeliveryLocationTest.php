<?php

use App\Domain\Orders\Actions\ChangeDeliveryAddress;
use App\Domain\Sales\Cart as CartStore;
use App\Livewire\Store\Cart;
use App\Models\Order;
use App\Models\ShippingZone;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    storefrontOrganization();
});

/** Pedido vivo diligenciado, listo para pedir. */
function locationOrderForm(): Testable
{
    $variant = sellableVariant(price: 50_000);
    app(CartStore::class)->add($variant->id, 1);
    $zone = ShippingZone::factory()->create(['fee' => 6_000, 'allows_cash_on_delivery' => true]);

    return Livewire::test(Cart::class)
        ->set('zoneId', $zone->id)
        ->set('name', 'Laura Gómez')
        ->set('phone', '300 111 2233')
        ->set('address', 'Calle 5 # 38-25')
        ->set('neighborhood', 'San Fernando')
        ->set('paymentMethod', 'cash_on_delivery')
        ->set('acceptsPolicy', true);
}

it('guarda en el pedido la ubicación que comparte el cliente al pedir', function () {
    locationOrderForm()
        ->call('setDeliveryLocation', ['lat' => 3.4372201, 'lng' => -76.5224987, 'accuracy' => 18.4])
        ->assertHasNoErrors()
        ->assertSee('Ubicación guardada')
        ->call('placeOrder')
        ->assertHasNoErrors();

    $order = Order::query()->sole();

    expect($order->delivery_lat)->toBe('3.437220')
        ->and($order->delivery_lng)->toBe('-76.522499')
        ->and($order->delivery_location_accuracy)->toBe(18)
        ->and($order->deliveryMapUrl())->toBe('https://www.google.com/maps?q=3.437220,-76.522499');
});

it('la ubicación es opcional y se puede quitar', function () {
    locationOrderForm()
        ->call('setDeliveryLocation', ['lat' => 3.43, 'lng' => -76.52, 'accuracy' => 30])
        ->call('clearDeliveryLocation')
        ->assertSee('Usar mi ubicación actual')
        ->call('placeOrder')
        ->assertHasNoErrors();

    expect(Order::query()->sole()->hasDeliveryLocation())->toBeFalse();
});

it('rechaza lecturas imprecisas o inválidas y no deja escribirla a mano', function () {
    $form = locationOrderForm()
        ->call('setDeliveryLocation', ['lat' => 3.43, 'lng' => -76.52, 'accuracy' => 5_000])
        ->assertHasErrors('deliveryLocation')
        ->assertSet('deliveryLocation', null)
        ->call('setDeliveryLocation', ['lat' => 'abc', 'lng' => 200])
        ->assertHasErrors('deliveryLocation');

    expect(fn () => $form->set('deliveryLocation', ['lat' => '1', 'lng' => '1', 'accuracy' => null]))->toThrow(Exception::class);
});

it('si el cliente cambia la dirección se borra la ubicación anterior', function () {
    $order = placeOrder([sellableVariant()->id => 1]);
    $order->forceFill(['delivery_lat' => '3.437220', 'delivery_lng' => '-76.522499'])->save();
    $change = app(ChangeDeliveryAddress::class);

    $change->byCustomer($order, 'Calle 5 # 38-25', 'San Fernando', 'Apto 502');
    expect($order->fresh()->hasDeliveryLocation())->toBeTrue();

    $change->byCustomer($order->fresh(), 'Carrera 100 # 11-60', 'Ciudad Jardín', 'Apto 502');
    expect($order->fresh()->hasDeliveryLocation())->toBeFalse();
});
