<?php

use App\Domain\Bonuses\CustomerBonuses;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\OrderRuleException;
use App\Domain\Sales\Cart as CartStore;
use App\Enums\BonusStatus;
use App\Enums\OrderStatus;
use App\Filament\Resources\CustomerBonuses\Pages\ManageCustomerBonuses;
use App\Filament\Resources\Customers\Pages\ManageCustomers;
use App\Livewire\Store\Checkout;
use App\Models\Customer;
use App\Models\CustomerBonus;
use App\Models\Order;
use App\Models\ShippingZone;
use App\Models\User;
use App\Support\CurrentOrganization;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** Cliente registrado en la tienda (usuario con portal de cliente). */
function registeredCustomer(string $phone = '573001112233'): User
{
    $customer = Customer::factory()->create(['phone' => $phone]);
    $user = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->id(), 'customer_id' => $customer->id, 'phone' => $phone]);
    $user->assignRole('customer');

    return $user;
}

function checkoutAs(User $user, ShippingZone $zone): Testable
{
    return Livewire::actingAs($user)->test(Checkout::class)
        ->set('name', 'Laura Gómez')->set('phone', '3001112233')->set('zoneId', $zone->id)
        ->set('address', 'Calle 5 # 38-25')->set('neighborhood', 'San Fernando')
        ->set('paymentMethod', 'bank_transfer')->set('acceptsPolicy', true);
}

describe('tienda', function () {
    beforeEach(function () {
        (new RolesAndPermissionsSeeder)->run();
        storefrontOrganization();
    });

    it('el cliente con sesión usa su bono al pedir: descuenta de los productos y no del envío', function () {
        $user = registeredCustomer();
        $bonus = CustomerBonus::factory()->create(['customer_id' => $user->customer_id, 'amount' => 20_000]);
        $zone = ShippingZone::factory()->create(['fee' => 8_000]);
        app(CartStore::class)->add(sellableVariant(price: 119_000)->id, 1);

        checkoutAs($user, $zone)
            ->assertSee($bonus->code)->assertSee('−$20.000')
            ->call('placeOrder')->assertHasNoErrors();

        $order = Order::query()->sole();

        expect($order->discount_total)->toBe(20_000)
            ->and($order->shipping_fee)->toBe(8_000)
            ->and($order->total)->toBe(119_000 - 20_000 + 8_000)
            ->and($bonus->refresh()->status)->toBe(BonusStatus::Used)
            ->and($bonus->order_id)->toBe($order->id);

        // Si el pedido se cancela, el bono vuelve a quedar disponible.
        actingAsRoleInCurrentOrganization('admin');
        app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, auth()->user(), 'Cliente desistió');

        expect($bonus->refresh()->status)->toBe(BonusStatus::Available)->and($bonus->order_id)->toBeNull();
    });

    it('el cliente puede no usar el bono y la compra mínima se respeta', function () {
        $user = registeredCustomer();
        $bonus = CustomerBonus::factory()->create(['customer_id' => $user->customer_id, 'amount' => 10_000, 'min_purchase' => 200_000]);
        $zone = ShippingZone::factory()->create(['fee' => 0]);
        app(CartStore::class)->add(sellableVariant(price: 119_000)->id, 1);

        checkoutAs($user, $zone)->assertSee('agrega $81.000 más para usarlo')->call('placeOrder')->assertHasNoErrors();
        expect(Order::query()->sole()->discount_total)->toBe(0)->and($bonus->refresh()->status)->toBe(BonusStatus::Available);

        $bonus->update(['min_purchase' => null]);
        app(CartStore::class)->add(sellableVariant(price: 50_000)->id, 1);
        checkoutAs($user, $zone)->set('useBonus', false)->call('placeOrder')->assertHasNoErrors();

        expect(Order::query()->latest('id')->first()->discount_total)->toBe(0)->and($bonus->refresh()->status)->toBe(BonusStatus::Available);
    });

    it('un bono vencido, anulado o de otro cliente no se puede usar', function () {
        $user = registeredCustomer();
        $other = registeredCustomer('573009998877');
        $customer = Customer::query()->findOrFail($user->customer_id);
        $order = placeOrder([sellableVariant()->id => 1]);

        $expired = CustomerBonus::factory()->create(['customer_id' => $customer->id, 'expires_at' => now()->subDay()]);
        $foreign = CustomerBonus::factory()->create(['customer_id' => $other->customer_id]);

        expect(fn () => app(CustomerBonuses::class)->redeem($expired->id, $customer, $order, 119_000))->toThrow(OrderRuleException::class)
            ->and(fn () => app(CustomerBonuses::class)->redeem($foreign->id, $customer, $order, 119_000))->toThrow(OrderRuleException::class, 'Ese bono no es de tu cuenta.')
            ->and($expired->displayStatus())->toBe('Vencido')
            ->and(app(CustomerBonuses::class)->bestFor($customer->id, 119_000))->toBeNull();
    });

    it('el registro da el bono de bienvenida configurado y lo muestra en Mi cuenta', function () {
        app(CurrentOrganization::class)->get()?->update(['welcome_bonus_amount' => 15_000, 'welcome_bonus_min_purchase' => 50_000, 'welcome_bonus_days' => 30]);

        $this->get(route('store.register'))->assertSee('bono de $15.000')->assertSee('novedades, publicidad');
        $this->post(route('store.register.store'), [
            'name' => 'Laura Gómez', 'email' => 'laura@example.com', 'phone' => '300 111 2233',
            'password' => 'clave-segura-1', 'password_confirmation' => 'clave-segura-1', 'accepts_policy' => '1',
        ])->assertRedirect(route('store.account'));

        $bonus = CustomerBonus::query()->sole();

        expect($bonus->amount)->toBe(15_000)
            ->and($bonus->min_purchase)->toBe(50_000)
            ->and($bonus->reason)->toBe('Bono de bienvenida')
            ->and($bonus->expires_at->isSameDay(now()->addDays(30)))->toBeTrue();

        $this->get(route('store.account'))->assertSee('Mis bonos')->assertSee($bonus->code);
    });

    it('el visitante ve la invitación a registrarse y la tienda abre en claro', function () {
        app(CurrentOrganization::class)->get()?->update(['welcome_bonus_amount' => 10_000]);

        $this->get(route('store.home'))->assertOk()
            ->assertSee('data-welcome-invite', false)
            ->assertSee('Regístrate y gana $10.000')
            ->assertSee("dataset.accountMode ?? 'light'", false)
            ->assertDontSee("dataset.accountMode ?? 'system'", false);

        $this->get(route('store.register'))->assertDontSee('data-welcome-invite', false);
        $this->actingAs(registeredCustomer())->get(route('store.home'))->assertDontSee('data-welcome-invite', false);
    });
});

describe('panel', function () {
    beforeEach(fn () => Filament::setCurrentPanel('admin'));

    it('el administrador ve quién tiene cuenta y acepta novedades, y da bonos solo a registrados', function () {
        actingAsRole('admin');
        $registered = Customer::query()->findOrFail(registeredCustomer()->customer_id);
        $registered->update(['marketing_consent_at' => now()]);
        $guest = Customer::factory()->create();

        Livewire::test(ManageCustomers::class)
            ->assertCanSeeTableRecords([$registered, $guest])
            ->set('activeTab', 'registered')->assertCanSeeTableRecords([$registered])->assertCanNotSeeTableRecords([$guest])
            ->set('activeTab', 'marketing')->assertCanSeeTableRecords([$registered])->assertCanNotSeeTableRecords([$guest])
            ->set('activeTab', 'all')
            ->assertTableActionHidden('giveBonus', $guest)
            ->callTableBulkAction('giveBonus', [$registered, $guest], ['amount' => 25_000, 'expires_at' => now()->addDays(10)->toDateString(), 'reason' => 'Cliente frecuente'])
            ->assertHasNoTableBulkActionErrors();

        $bonus = CustomerBonus::query()->sole();

        expect($bonus->customer_id)->toBe($registered->id)
            ->and($bonus->amount)->toBe(25_000)
            ->and($bonus->reason)->toBe('Cliente frecuente')
            ->and($bonus->code)->toBe('BONO-00001');

        Livewire::test(ManageCustomerBonuses::class)
            ->assertCanSeeTableRecords([$bonus])
            ->callTableAction('cancel', $bonus);

        expect($bonus->refresh()->status)->toBe(BonusStatus::Cancelled);
    });

    it('sin permiso de bonos no se pueden dar ni anular', function () {
        $user = actingAsRole('customer_service');
        $customer = Customer::query()->findOrFail(registeredCustomer()->customer_id);
        $bonus = CustomerBonus::factory()->create(['customer_id' => $customer->id]);

        Livewire::test(ManageCustomers::class)->assertTableActionHidden('giveBonus', $customer)->assertTableBulkActionHidden('giveBonus');
        Livewire::test(ManageCustomerBonuses::class)->assertTableActionHidden('cancel', $bonus);

        expect(fn () => app(CustomerBonuses::class)->grant([$customer], 10_000, null, null, null, $user))->toThrow(OrderRuleException::class)
            ->and(fn () => app(CustomerBonuses::class)->cancel($bonus, $user))->toThrow(OrderRuleException::class);
    });
});

/** Personal con rol en la organización actual (sin crear otra). */
function actingAsRoleInCurrentOrganization(string $role): User
{
    $user = User::factory()->create(['organization_id' => app(CurrentOrganization::class)->id()]);
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

describe('aviso de registro configurable', function () {
    beforeEach(function () {
        (new RolesAndPermissionsSeeder)->run();
        storefrontOrganization();
    });

    it('vuelve a salir según las horas configuradas y se puede apagar', function () {
        app(CurrentOrganization::class)->get()?->update(['welcome_invite_hours' => 6]);
        $this->get(route('store.home'))->assertSee('data-welcome-invite', false)->assertSee('< 6 * 36e5', false);

        app(CurrentOrganization::class)->get()?->update(['welcome_invite_enabled' => false]);
        $this->get(route('store.home'))->assertDontSee('data-welcome-invite', false);
    });
});
