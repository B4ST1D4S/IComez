<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\AccessRuleException;
use App\Domain\Orders\CheckoutData;
use App\Models\Customer;
use App\Models\Supplier;
use App\Models\User;
use App\Support\CurrentOrganization;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * El administrador crea un usuario (personal, vendedor, proveedor o cliente) con una
 * contraseña generada que se muestra una sola vez (ADR-011). Requiere users.manage.
 */
class CreateUserAccount
{
    /**
     * @return array{user: User, password: string}
     */
    public function handle(string $name, string $email, ?string $phone, string $role, User $by, ?int $supplierId = null): array
    {
        if (! $by->can('users.manage')) {
            throw new AccessRuleException('No tienes permiso para crear usuarios.');
        }

        self::assertCanAssignRole($role, $by);

        if ($role === 'supplier' && ($supplierId === null || ! Supplier::query()->whereKey($supplierId)->exists())) {
            throw new AccessRuleException('Elige el proveedor al que pertenece el usuario.');
        }

        $normalizedPhone = $phone !== null && $phone !== '' ? CheckoutData::normalizePhone($phone) : null;

        if (in_array($role, ['customer', 'seller'], true) && $normalizedPhone === null) {
            throw new AccessRuleException('Escribe un celular colombiano válido.');
        }

        $email = mb_strtolower(trim($email));

        if (User::query()->where('email', $email)->exists()) {
            throw new AccessRuleException('Ya existe un usuario con ese correo.');
        }

        $password = Str::password(14, symbols: false);

        $user = DB::transaction(function () use ($name, $email, $normalizedPhone, $role, $supplierId, $password): User {
            $user = new User(['name' => trim($name), 'email' => $email, 'phone' => $normalizedPhone, 'password' => $password, 'is_active' => true]);
            $user->forceFill([
                'organization_id' => app(CurrentOrganization::class)->getOrFail()->id,
                'supplier_id' => $role === 'supplier' ? $supplierId : null,
            ]);

            if ($role === 'customer') {
                $customer = Customer::query()->firstOrCreate(['phone' => $normalizedPhone], ['name' => trim($name), 'email' => $email]);

                if (User::query()->where('customer_id', $customer->id)->exists()) {
                    throw new AccessRuleException('Ese celular ya tiene una cuenta de cliente.');
                }

                $user->customer_id = $customer->id;
            }

            $user->save();
            $user->assignRole($role);

            return $user;
        });

        return ['user' => $user, 'password' => $password];
    }

    /** Solo un superadministrador puede dar el rol de superadministrador. */
    public static function assertCanAssignRole(string $role, User $by): void
    {
        $valid = $role === Permissions::SUPER_ADMIN || isset(Permissions::ROLES[$role]) || isset(Permissions::PORTAL_ROLES[$role]);

        if (! $valid) {
            throw new AccessRuleException('Rol no válido.');
        }

        if ($role === Permissions::SUPER_ADMIN && ! $by->hasRole(Permissions::SUPER_ADMIN)) {
            throw new AccessRuleException('Solo un superadministrador puede crear otro superadministrador.');
        }
    }

    /**
     * Roles para el formulario del panel según quién crea.
     *
     * @return array<string, string>
     */
    public static function assignableRoles(User $by): array
    {
        $roles = [];

        foreach (array_keys(Permissions::ROLES) as $role) {
            $roles[$role] = 'Personal · '.Permissions::roleLabel($role);
        }

        foreach (Permissions::PORTAL_ROLES as $role => $label) {
            $roles[$role] = 'Portal · '.$label;
        }

        if ($by->hasRole(Permissions::SUPER_ADMIN)) {
            $roles = [Permissions::SUPER_ADMIN => 'Personal · Superadministrador'] + $roles;
        }

        return $roles;
    }
}
