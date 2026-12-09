<?php

use App\Domain\Orders\Actions\PlaceOrder;
use App\Domain\Orders\ChatOrderParser;
use App\Domain\Orders\CheckoutData;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Sales\Cart as CartStore;
use App\Enums\PaymentMethod;
use App\Enums\SalesChannel;
use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ShippingZone;
use App\Support\WhatsApp;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Livewire\Livewire;

it('registra un pedido de WhatsApp desde el panel con las reglas de la tienda', function () {
    $user = actingAsRole('sales');
    $variant = sellableVariant(price: 30_000);
    $zone = ShippingZone::factory()->inactive()->create(['name' => 'Yumbo', 'fee' => 10_000]);

    Livewire::test(CreateOrder::class)
        ->fillForm([
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 3]],
            'channel' => 'whatsapp',
            'phone' => '310 222 3344',
            'name' => 'Pedro Ruiz',
            'shipping_zone_id' => $zone->id,
            'shipping_fee_override' => '7.000',
            'payment_method' => 'cash',
            'address' => 'Carrera 10 # 5-20',
            'accepts_policy' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $order = Order::query()->with('statusChanges')->sole();

    expect($order->channel)->toBe(SalesChannel::WhatsApp)
        ->and($order->payment_method)->toBe(PaymentMethod::Cash)
        ->and($order->subtotal)->toBe(90_000)
        ->and($order->shipping_fee)->toBe(7_000)
        ->and($order->total)->toBe(97_000)
        ->and($order->customer_phone)->toBe('573102223344')
        ->and($order->statusChanges->sole()->user_id)->toBe($user->id)
        ->and($order->statusChanges->sole()->note)->toContain('WhatsApp');
});

it('exige la autorización de datos del cliente', function () {
    actingAsRole('sales');
    $variant = sellableVariant();

    Livewire::test(CreateOrder::class)
        ->fillForm([
            'items' => [['product_variant_id' => $variant->id, 'quantity' => 1]],
            'phone' => '3102223344', 'name' => 'Pedro Ruiz', 'address' => 'Carrera 10 # 5-20',
            'shipping_zone_id' => ShippingZone::factory()->create()->id,
            'accepts_policy' => false,
        ])
        ->call('create')
        ->assertHasFormErrors(['accepts_policy']);

    expect(Order::query()->count())->toBe(0);
});

it('llena nombre y dirección si el celular ya es cliente', function () {
    actingAsRole('sales');
    $order = placeOrder([sellableVariant()->id => 1]);

    Livewire::test(CreateOrder::class)
        ->fillForm(['phone' => '300 111 2233'])
        ->assertSchemaStateSet(['name' => $order->customer->name, 'address' => 'Calle 5 # 38-25', 'shipping_zone_id' => $order->shipping_zone_id]);
});

it('pegar el mensaje de «Terminar por WhatsApp» llena los productos', function () {
    actingAsRole('sales');
    $first = sellableVariant(price: 13_000);
    $second = sellableVariant(price: 20_000);
    $cart = app(CartStore::class);
    $cart->add($first->id, 2);
    $cart->add($second->id, 1);
    $message = WhatsApp::cartMessage($cart->lines());

    expect(ChatOrderParser::parse($message)['items'])->toBe([
        ['product_variant_id' => $first->id, 'quantity' => 2],
        ['product_variant_id' => $second->id, 'quantity' => 1],
    ])->and(ChatOrderParser::parse('• 1 × Algo (PROD-999999)')['unknown'])->toBe(['PROD-999999']);
});

it('solo el personal con permiso registra pedidos fuera de la web', function () {
    $user = actingAsRole('inventory');
    $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
    $user->save();
    $variant = sellableVariant();
    $zone = ShippingZone::factory()->create();

    $this->get('/admin/pedidos/registrar')->assertForbidden();

    expect(fn () => app(PlaceOrder::class)->handle([$variant->id => 1], new CheckoutData(
        name: 'Pedro', phone: '573102223344', email: null, shippingZoneId: $zone->id, address: 'Carrera 10 # 5-20',
        neighborhood: null, addressDetails: null, notes: null, paymentMethod: PaymentMethod::Cash, acceptsDataPolicy: true,
        channel: SalesChannel::Instagram, recordedById: $user->id,
    )))->toThrow(OrderRuleException::class, 'permiso');

    expect(Customer::query()->count())->toBe(0);
});

it('la tienda no acepta envío acordado ni efectivo directo', function () {
    storefrontOrganization();
    $variant = sellableVariant();
    $zone = ShippingZone::factory()->create();
    $data = fn (PaymentMethod $method, ?int $fee) => new CheckoutData(
        name: 'Pedro', phone: '573102223344', email: null, shippingZoneId: $zone->id, address: 'Carrera 10 # 5-20',
        neighborhood: null, addressDetails: null, notes: null, paymentMethod: $method, acceptsDataPolicy: true,
        shippingFeeOverride: $fee,
    );

    expect(fn () => app(PlaceOrder::class)->handle([$variant->id => 1], $data(PaymentMethod::Cash, null)))->toThrow(OrderRuleException::class)
        ->and(fn () => app(PlaceOrder::class)->handle([$variant->id => 1], $data(PaymentMethod::BankTransfer, 0)))->toThrow(OrderRuleException::class);
});
