<?php

use App\Domain\Orders\Actions\ChangePaymentMethod;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Sales\Cart as CartStore;
use App\Enums\PaymentMethod;
use App\Filament\Pages\CommercialSettings;
use App\Livewire\Store\Checkout;
use App\Models\Order;
use App\Models\ShippingZone;
use App\Support\CurrentOrganization;
use App\Support\PaymentOptions;
use Filament\Facades\Filament;
use Livewire\Livewire;

/** Activa un medio propio «Sistema de separado» en la organización actual. */
function enableLayaway(bool $active = true): void
{
    app(CurrentOrganization::class)->get()?->update(['payment_options' => [
        ...PaymentOptions::DEFAULTS,
        'custom' => [['name' => 'Sistema de separado', 'description' => 'Separa con el 30 % y paga en abonos.', 'active' => $active]],
    ]]);
}

it('el administrador crea medios de pago propios desde Configuración comercial', function () {
    Filament::setCurrentPanel('admin');
    $user = actingAsRole('admin', ['is_vat_responsible' => true, 'whatsapp_number' => '573001234567']);

    Livewire::test(CommercialSettings::class)
        ->set('data.payment_options.custom', [
            ['key' => null, 'name' => 'Sistema de separado', 'description' => 'Separa con el 30 %.', 'active' => true],
            ['key' => null, 'name' => 'Sistema de separado', 'description' => '', 'active' => false],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $custom = PaymentOptions::normalize((array) $user->organization->fresh()->payment_options)['custom'];

    expect($custom)->toHaveCount(2)
        ->and($custom[0])->toMatchArray(['key' => 'sistema-de-separado', 'name' => 'Sistema de separado', 'active' => true])
        ->and($custom[1]['key'])->toBe('sistema-de-separado-2')
        ->and(app(PaymentOptions::class)->panelOptions($user->organization->fresh()))->toHaveKey('custom:sistema-de-separado')
        ->and(app(PaymentOptions::class)->panelOptions($user->organization->fresh()))->not->toHaveKey('custom:sistema-de-separado-2');
});

it('el cliente elige el medio propio en la tienda y el pedido queda con su nombre', function () {
    storefrontOrganization();
    enableLayaway();
    $zone = ShippingZone::factory()->create(['fee' => 8_000]);
    app(CartStore::class)->add(sellableVariant()->id, 1);

    Livewire::test(Checkout::class)
        ->assertSee('Sistema de separado')->assertSee('Separa con el 30 % y paga en abonos.')
        ->set('name', 'Laura Gómez')->set('phone', '3001112233')->set('zoneId', $zone->id)
        ->set('address', 'Calle 5 # 38-25')->set('neighborhood', 'San Fernando')
        ->set('paymentMethod', 'custom:sistema-de-separado')->set('acceptsPolicy', true)
        ->call('placeOrder')->assertHasNoErrors();

    $order = Order::query()->sole();

    expect($order->payment_method)->toBe(PaymentMethod::Custom)
        ->and($order->payment_method_name)->toBe('Sistema de separado')
        ->and($order->paymentMethodLabel())->toBe('Sistema de separado');

    $this->get(route('store.tracking', $order->tracking_token))->assertOk()->assertSee('Sistema de separado');
});

it('un medio propio apagado no se ofrece ni se puede forzar', function () {
    storefrontOrganization();
    enableLayaway(active: false);
    $zone = ShippingZone::factory()->create();
    app(CartStore::class)->add(sellableVariant()->id, 1);

    Livewire::test(Checkout::class)
        ->assertDontSee('Sistema de separado')
        ->set('name', 'Laura Gómez')->set('phone', '3001112233')->set('zoneId', $zone->id)
        ->set('address', 'Calle 5 # 38-25')->set('paymentMethod', 'custom:sistema-de-separado')->set('acceptsPolicy', true)
        ->call('placeOrder')->assertHasErrors('paymentMethod');

    expect(Order::query()->count())->toBe(0);
});

it('el equipo cambia el pedido a un medio propio y queda en el historial', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => true]);
    enableLayaway();
    $order = placeOrder([sellableVariant()->id => 1]);

    app(ChangePaymentMethod::class)->handle($order, PaymentMethod::Custom, $user, null, 'Sistema de separado');

    expect($order->refresh()->paymentMethodLabel())->toBe('Sistema de separado')
        ->and(fn () => app(ChangePaymentMethod::class)->handle($order, PaymentMethod::Custom, $user, null, 'Otro que no existe'))
        ->toThrow(OrderRuleException::class);
});
