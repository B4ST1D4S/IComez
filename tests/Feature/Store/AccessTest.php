<?php

use App\Domain\Access\AccessRuleException;
use App\Domain\Access\AccountCredentials;
use App\Domain\Access\Actions\CreateUserAccount;
use App\Domain\Access\Actions\ReviewSellerApplication;
use App\Domain\Access\Actions\UpdateUserAccess;
use App\Domain\Orders\Actions\PlaceOrder;
use App\Domain\Orders\CheckoutData;
use App\Domain\Sellers\SellerCredentials;
use App\Domain\Sellers\SellerReferrals;
use App\Enums\DocumentType;
use App\Enums\PaymentMethod;
use App\Enums\SellerApplicationStatus;
use App\Filament\Resources\SellerApplications\Pages\ListSellerApplications;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Livewire\Store\Checkout;
use App\Models\Customer;
use App\Models\SellerApplication;
use App\Models\ShippingZone;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\AccountCredentialsMail;
use App\Notifications\SellerWelcome;
use App\Support\CurrentOrganization;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

beforeEach(function () {
    (new RolesAndPermissionsSeeder)->run();
    storefrontOrganization();
});

/** @return array<string, mixed> */
function registrationForm(array $overrides = []): array
{
    return array_merge([
        'name' => 'Laura Gómez',
        'email' => 'Laura@Example.com',
        'phone' => '300 111 2233',
        'password' => 'clave-segura-1',
        'password_confirmation' => 'clave-segura-1',
        'accepts_policy' => '1',
        'accepts_marketing' => '1',
    ], $overrides);
}

function portalUser(string $role, array $attributes = []): User
{
    $user = User::factory()->create(array_merge(['organization_id' => app(CurrentOrganization::class)->id(), 'password' => 'clave-segura-1'], $attributes));
    $user->assignRole($role);

    return $user;
}

it('el cliente se registra con rol cliente, autorizaciones y queda con sesión en Mi cuenta', function () {
    $this->post(route('store.register.store'), registrationForm())->assertRedirect(route('store.account'));

    $user = User::query()->where('email', 'laura@example.com')->sole();
    $customer = $user->customer;

    expect($user->portal())->toBe('customer')
        ->and($user->isStaff())->toBeFalse()
        ->and($customer->phone)->toBe('573001112233')
        ->and($customer->data_consent_at)->not->toBeNull()
        ->and($customer->marketing_consent_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
    $this->get(route('store.account'))->assertOk()->assertSee('Mi cuenta');
});

it('el registro exige autorización de datos y no deja tomar un celular que ya tiene cuenta', function () {
    $this->post(route('store.register.store'), registrationForm(['accepts_policy' => null]))->assertSessionHasErrors('accepts_policy');

    $this->post(route('store.register.store'), registrationForm());
    auth()->logout();

    $this->post(route('store.register.store'), registrationForm(['email' => 'otra@example.com']))->assertSessionHasErrors('email');
    expect(User::query()->count())->toBe(1);
});

it('Mi cuenta no muestra pedidos hechos sin sesión aunque el celular coincida', function () {
    $guestOrder = placeOrder([sellableVariant()->id => 1], phone: '573001112233');

    $this->post(route('store.register.store'), registrationForm());

    expect(Customer::query()->count())->toBe(1);
    $this->get(route('store.account'))->assertOk()->assertDontSee($guestOrder->code);
});

it('el ingreso lleva a cada quien a su portal', function (string $role, string $route) {
    $attributes = match ($role) {
        'supplier' => ['supplier_id' => Supplier::factory()->create()->id],
        'seller' => ['profile_completed_at' => now()],
        default => [],
    };
    $user = portalUser($role, $attributes);

    $this->post(route('store.login.attempt'), ['email' => $user->email, 'password' => 'clave-segura-1'])
        ->assertRedirect(route($route));
    $this->get(route($route))->assertOk();
})->with([
    'cliente' => ['customer', 'store.account'],
    'vendedor' => ['seller', 'store.seller-portal'],
    'proveedor' => ['supplier', 'store.supplier-portal'],
]);

it('el personal ingresa por la tienda pidiendo su código de dos pasos en la misma página', function () {
    $staff = portalUser('admin');
    $provider = app(AppAuthentication::class);
    $secret = $provider->generateSecret();
    $staff->saveAppAuthenticationSecret($secret);
    $staff->save();

    $this->post(route('store.login.attempt'), ['email' => $staff->email, 'password' => 'clave-segura-1'])
        ->assertRedirect(route('store.login.mfa'));
    $this->assertGuest();

    $this->post(route('store.login.mfa.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $code = (new Google2FA)->getCurrentOtp($secret);
    $this->post(route('store.login.mfa.verify'), ['code' => $code])->assertRedirect(route('filament.admin.pages.dashboard'));
    $this->assertAuthenticatedAs($staff);
    $this->get('/admin')->assertOk();
});

it('la verificación del personal no se puede usar sin haber validado la contraseña', function () {
    $this->get(route('store.login.mfa'))->assertRedirect(route('store.login'));
    $this->post(route('store.login.mfa.verify'), ['code' => '123456'])->assertRedirect(route('store.login'));
    $this->assertGuest();
});

it('los usuarios de portal nunca entran al panel ni a portales ajenos', function () {
    $customer = portalUser('customer');
    $seller = portalUser('seller');

    expect($customer->canAccessPanel(Filament::getPanel('admin')))->toBeFalse()
        ->and($seller->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();

    $this->actingAs($customer)->get(route('store.seller-portal'))->assertRedirect(route('store.account'));
    $this->actingAs($seller)->get(route('store.account'))->assertRedirect(route('store.seller-portal'));
    $this->actingAs($customer)->get('/admin')->assertForbidden();
});

it('bloquea el ingreso tras varios intentos fallidos y no revela si el correo existe', function () {
    $user = portalUser('customer');

    foreach (range(1, 5) as $attempt) {
        $this->post(route('store.login.attempt'), ['email' => $user->email, 'password' => 'mala'])->assertSessionHasErrors('email');
    }

    $this->post(route('store.login.attempt'), ['email' => $user->email, 'password' => 'clave-segura-1'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->post(route('password.email'), ['email' => 'no-existe@example.com'])->assertSessionHas('status');
});

it('el pedido de un cliente con sesión queda en su cuenta y el checkout trae sus datos', function () {
    $this->post(route('store.register.store'), registrationForm());
    $user = User::query()->where('email', 'laura@example.com')->sole();

    Livewire::actingAs($user)->test(Checkout::class)
        ->assertSet('name', 'Laura Gómez')
        ->assertSet('phone', '3001112233');

    $order = app(PlaceOrder::class)->handle([sellableVariant()->id => 1], new CheckoutData(
        name: 'Laura Gómez', phone: '573001112233', email: 'laura@example.com', shippingZoneId: ShippingZone::factory()->create()->id,
        address: 'Calle 5', neighborhood: null, addressDetails: null, notes: null,
        paymentMethod: PaymentMethod::BankTransfer, acceptsDataPolicy: true, userId: $user->id,
    ));

    expect($order->user_id)->toBe($user->id)->and($order->customer_id)->toBe($user->customer_id);
    $this->actingAs($user)->get(route('store.account'))->assertSee($order->code);
});

it('la solicitud de vendedor queda por revisar y al aprobarla se crea el usuario vendedor', function () {
    $this->post(route('store.seller-application.store'), [
        'name' => 'Pedro Ruiz', 'email' => 'pedro@example.com', 'phone' => '3105556677',
        'sales_channels' => 'Instagram', 'accepts_policy' => '1',
    ])->assertSessionHas('status');

    $application = SellerApplication::query()->sole();
    expect($application->status)->toBe(SellerApplicationStatus::Pending);

    $admin = actingAsRole('admin', ['slug' => 'otra']);
    app(CurrentOrganization::class)->set($application->organization);
    $admin->forceFill(['organization_id' => $application->organization_id])->save();

    $password = app(ReviewSellerApplication::class)->handle($application, true, $admin);
    $seller = User::query()->where('email', 'pedro@example.com')->sole();

    expect($password)->toBeString()
        ->and($seller->portal())->toBe('seller')
        ->and($application->fresh()->status)->toBe(SellerApplicationStatus::Approved)
        // Su enlace lleva su código registrado, no su nombre.
        ->and($seller->referral_code)->toMatch('/^pr1[a-z2-9]{3}$/');
});

it('al aprobar se elige enviar el usuario y la contraseña por WhatsApp y por correo', function () {
    Notification::fake();
    actingAsRole('admin');
    $application = SellerApplication::factory()->create(['name' => 'Jhon Paredes', 'email' => 'jhon@example.com', 'phone' => '573158828248']);

    Livewire::test(ListSellerApplications::class)
        ->callTableAction('approve', $application, data: ['send_via' => [SellerCredentials::WHATSAPP, SellerCredentials::EMAIL]])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Vendedor aprobado');

    $seller = User::query()->where('email', 'jhon@example.com')->sole();
    Notification::assertSentTo($seller, SellerWelcome::class);
    expect($seller->referral_code)->toMatch('/^jp1[a-z2-9]{3}$/')->and(SellerReferrals::initials('Jhon Paredes de la Rosso'))->toBe('jpr');

    $link = app(SellerCredentials::class)->deliver($seller, 'clave-temporal-1', [SellerCredentials::WHATSAPP]);
    expect($link)->toStartWith('https://wa.me/573158828248?text=')
        ->and(rawurldecode((string) $link))->toContain('Usuario: jhon@example.com')->toContain('Contraseña: clave-temporal-1');
    Notification::assertSentToTimes($seller, SellerWelcome::class, 1);
});

it('el vendedor nuevo completa sus datos antes de usar su portal', function () {
    $seller = portalUser('seller', ['phone' => '573001112233']);
    $this->actingAs($seller);

    $this->get(route('store.seller-portal'))->assertRedirect(route('store.seller-portal.profile'));
    $this->get(route('store.seller-portal.profile'))->assertOk()->assertSee('Completa tus datos');

    $this->put(route('store.seller-portal.profile.update'), ['document_type' => 'CC', 'document_number' => '', 'email' => $seller->email, 'phone' => '3001112233', 'address' => ''])
        ->assertSessionHasErrors(['document_number', 'address']);

    $this->put(route('store.seller-portal.profile.update'), [
        'document_type' => 'CC', 'document_number' => '1.144.123.456', 'email' => 'Nuevo@Example.com',
        'phone' => '300 111 2233', 'phone_secondary' => '310 987 6543', 'address' => 'Calle 10 # 5-20, Cali',
    ])->assertRedirect(route('store.seller-portal'));

    $seller->refresh();
    expect($seller->document_type)->toBe(DocumentType::CitizenId)
        ->and($seller->document_number)->toBe('1144123456')
        ->and($seller->email)->toBe('nuevo@example.com')
        ->and($seller->phone_secondary)->toBe('573109876543')
        ->and($seller->profile_completed_at)->not->toBeNull();

    $this->get(route('store.seller-portal'))->assertOk();
});

it('el administrador crea usuarios de proveedor y solo un superadministrador crea otro', function () {
    $admin = actingAsRole('admin');
    $supplier = Supplier::factory()->create();

    $created = app(CreateUserAccount::class)->handle('Ana ViralTech', 'ana@viraltech.test', null, 'supplier', $admin, $supplier->id);

    expect($created['user']->supplier_id)->toBe($supplier->id)
        ->and($created['user']->portal())->toBe('supplier')
        ->and(strlen($created['password']))->toBe(14);

    expect(fn () => app(CreateUserAccount::class)->handle('X', 'x@x.test', null, 'super_admin', $admin))
        ->toThrow(AccessRuleException::class, 'superadministrador')
        ->and(fn () => app(CreateUserAccount::class)->handle('Y', 'y@y.test', null, 'supplier', $admin))
        ->toThrow(AccessRuleException::class, 'proveedor')
        ->and(fn () => app(UpdateUserAccess::class)->handle($admin, 'customer', true, $admin))
        ->toThrow(AccessRuleException::class, 'ti mismo');

    $sales = actingAsRole('sales');
    expect(fn () => app(CreateUserAccount::class)->handle('Z', 'z@z.test', null, 'sales', $sales))
        ->toThrow(AccessRuleException::class, 'permiso');
});

it('muestra el botón Ingresar a visitantes y las páginas de acceso cargan', function () {
    $this->get(route('store.home'))->assertOk()->assertSee('Ingresar');
    $this->get(route('store.login'))->assertOk();
    $this->get(route('store.register'))->assertOk();
    $this->get(route('store.seller-application'))->assertOk();
    $this->get(route('password.request'))->assertOk();
    $this->get(route('store.account'))->assertRedirect(route('store.login'));
});

it('el correo para restablecer la contraseña sale en español y con el enlace de IComez', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'admin@icomez.test']);

    $this->post('/recuperar-contrasena', ['email' => 'ADMIN@icomez.test'])->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        $mail = $notification->toMail($user);

        expect($mail->subject)->toBe('Restablece tu contraseña de IComez')
            ->and($mail->actionText)->toBe('Crear nueva contraseña')
            ->and($mail->actionUrl)->toContain('/restablecer-contrasena/')
            ->and((string) $mail->render())->toContain('Recibimos una solicitud')->toContain('¡Hola!');

        return true;
    });
});

it('al crear un usuario o darle nueva contraseña se envían sus datos por correo y queda listo el WhatsApp', function () {
    Notification::fake();
    actingAsRole('admin');
    Filament::setCurrentPanel('admin');

    Livewire::test(ManageUsers::class)
        ->callTableAction('createUser', data: [
            'name' => 'Juan Martín', 'email' => 'juanmartin@example.com', 'phone' => '573142166210', 'portal_roles' => ['seller'],
            'send_via' => [AccountCredentials::WHATSAPP, AccountCredentials::EMAIL],
        ])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Contraseña de Juan Martín');

    $user = User::query()->where('email', 'juanmartin@example.com')->sole();
    Notification::assertSentTo($user, AccountCredentialsMail::class, fn (AccountCredentialsMail $mail) => ! $mail->isReset && strlen($mail->password) >= 10);

    $delivery = app(AccountCredentials::class)->deliver($user, 'clave-temporal-2', [AccountCredentials::WHATSAPP]);
    expect($delivery['emailed'])->toBeFalse()
        ->and($delivery['whatsapp'])->toStartWith('https://wa.me/573142166210?text=')
        ->and(rawurldecode((string) $delivery['whatsapp']))->toContain('Usuario: juanmartin@example.com')->toContain('Contraseña: clave-temporal-2')->toContain(route('store.login'));

    Livewire::test(ManageUsers::class)
        ->callTableAction('resetPassword', $user, data: ['send_via' => [AccountCredentials::EMAIL]])
        ->assertNotified('Contraseña de Juan Martín');

    Notification::assertSentTo($user, AccountCredentialsMail::class, fn (AccountCredentialsMail $mail) => $mail->isReset);
});
