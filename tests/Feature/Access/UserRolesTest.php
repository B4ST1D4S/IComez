<?php

use App\Domain\Access\AccessRuleException;
use App\Domain\Access\AccountCredentials;
use App\Domain\Access\Actions\CreateUserAccount;
use App\Domain\Access\Actions\UpdateUserAccess;
use App\Domain\Deliveries\Actions\AssignCourier;
use App\Enums\OrderStatus;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Http\Controllers\Store\AuthController;
use App\Models\Order;
use App\Models\Supplier;
use App\Models\User;
use App\Support\CurrentOrganization;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/**
 * D-63: una persona puede tener varios roles a la vez (p. ej. vendedor y mensajero, o
 * administrador, vendedor y mensajero). Sus permisos se suman y entra a todos sus portales.
 */
function rolesUser(array $roles, array $attributes = []): User
{
    $user = User::factory()->create(array_merge([
        'organization_id' => app(CurrentOrganization::class)->id(),
        'phone' => '573001112233',
        'profile_completed_at' => now(),
    ], $attributes));
    $user->assignRole($roles);

    return $user;
}

it('el administrador crea desde el panel un usuario vendedor y mensajero a la vez', function () {
    Notification::fake();
    actingAsRole('admin');
    Filament::setCurrentPanel('admin');

    Livewire::test(ManageUsers::class)
        ->callTableAction('createUser', data: [
            'name' => 'Pedro Ruiz', 'email' => 'pedro@example.com', 'phone' => '3142166210',
            'staff_roles' => [], 'portal_roles' => ['seller', 'courier'], 'send_via' => [],
        ])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Contraseña de Pedro Ruiz');

    $user = User::query()->where('email', 'pedro@example.com')->sole();

    expect($user->roleNames())->toEqualCanonicalizing(['seller', 'courier'])
        ->and($user->portals())->toBe(['seller', 'courier'])
        ->and(app(AccountCredentials::class)->message($user, 'x'))->toContain('Creamos tu cuenta como Vendedor y Mensajero.');
});

it('al editar roles y acceso se marcan varios roles y los permisos se suman', function () {
    $admin = actingAsRole('admin');
    Filament::setCurrentPanel('admin');
    $user = rolesUser(['sales']);

    Livewire::test(ManageUsers::class)
        ->mountTableAction('editAccess', $user)
        ->assertTableActionDataSet(['staff_roles' => ['sales'], 'portal_roles' => []])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    Livewire::test(ManageUsers::class)
        ->callTableAction('editAccess', $user, data: [
            'staff_roles' => ['sales', 'logistics'], 'portal_roles' => ['seller', 'courier'], 'phone' => '3001112233', 'is_active' => true,
        ])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Roles y acceso actualizados');

    $user->refresh();

    expect($user->roleNames())->toEqualCanonicalizing(['sales', 'logistics', 'seller', 'courier'])
        ->and($user->can('payments.register'))->toBeTrue()
        ->and($user->can('shipping.manage'))->toBeTrue()
        ->and($user->can('offers.view_costs'))->toBeFalse()
        ->and($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue()
        ->and($admin->is($user))->toBeFalse();
});

it('vendedor y mensajero entra a sus dos portales y puede recibir entregas', function () {
    $admin = actingAsRole('admin');
    $both = rolesUser(['seller', 'courier']);

    expect(AuthController::homeFor($both))->toBe(route('store.seller-portal'))
        ->and(array_column(AuthController::destinationsFor($both), 'label'))->toBe(['Portal de vendedor', 'Portal de mensajero']);

    $this->actingAs($both)->get(route('store.seller-portal'))->assertOk();
    $this->actingAs($both)->get(route('store.courier-portal'))->assertOk();
    $this->actingAs($both)->get(route('store.account'))->assertRedirect(route('store.seller-portal'));
    $this->actingAs($both)->get(route('store.home'))->assertOk()->assertSee('Portal de mensajero')->assertSee('data-account-places', false);

    $order = Order::factory()->create(['organization_id' => $admin->organization_id, 'status' => OrderStatus::Confirmed]);
    $delivery = app(AssignCourier::class)->handle($order, $both, $admin);

    expect($delivery->courier_id)->toBe($both->id)
        ->and($both->can('update', $delivery))->toBeTrue();
});

it('el administrador que también es vendedor y mensajero ve el panel y sus portales', function () {
    actingAsRole('admin');
    $person = rolesUser(['admin', 'seller', 'courier']);

    expect(AuthController::homeFor($person))->toBe(route('filament.admin.pages.dashboard'))
        ->and(array_column(AuthController::destinationsFor($person), 'label'))->toBe(['Panel', 'Portal de vendedor', 'Portal de mensajero'])
        ->and($person->canAccessPanel(Filament::getPanel('admin')))->toBeTrue();

    $this->actingAs($person)->get(route('store.seller-portal'))->assertOk();
    $this->actingAs($person)->get(route('store.courier-portal'))->assertOk();
});

it('proveedor y cliente van solos y nadie se quita su propio acceso', function () {
    $admin = actingAsRole('admin');
    $supplier = Supplier::factory()->create();

    expect(fn () => app(CreateUserAccount::class)->handle('X', 'x@x.test', '3001112233', ['supplier', 'seller'], $admin, $supplier->id))
        ->toThrow(AccessRuleException::class, 'va solo')
        ->and(fn () => app(CreateUserAccount::class)->handle('Y', 'y@y.test', '3001112233', ['customer', 'admin'], $admin))
        ->toThrow(AccessRuleException::class, 'va solo')
        ->and(fn () => app(CreateUserAccount::class)->handle('Z', 'z@z.test', null, [], $admin))
        ->toThrow(AccessRuleException::class, 'al menos un rol')
        ->and(fn () => app(CreateUserAccount::class)->handle('W', 'w@w.test', '3001112233', ['seller', 'super_admin'], $admin))
        ->toThrow(AccessRuleException::class, 'superadministrador')
        ->and(fn () => app(UpdateUserAccess::class)->handle($admin, ['seller', 'courier'], true, $admin))
        ->toThrow(AccessRuleException::class, 'a ti mismo');

    $kept = app(UpdateUserAccess::class)->handle($admin, ['admin', 'seller'], true, $admin, null, '3001112233');
    expect($kept->roleNames())->toEqualCanonicalizing(['admin', 'seller']);

    $noPhone = rolesUser(['courier'], ['phone' => null]);
    expect(fn () => app(UpdateUserAccess::class)->handle($noPhone, ['courier', 'seller'], true, $admin))
        ->toThrow(AccessRuleException::class, 'celular');
});

it('quien no administra usuarios no puede dar roles', function () {
    $sales = actingAsRole('sales');
    $user = rolesUser(['courier']);

    expect(fn () => app(UpdateUserAccess::class)->handle($user, ['courier', 'admin'], true, $sales))
        ->toThrow(AccessRuleException::class, 'permiso');
});
