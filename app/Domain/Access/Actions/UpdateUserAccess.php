<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\AccessRuleException;
use App\Domain\Orders\CheckoutData;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cambia roles, proveedor, celular y estado de un usuario, o le genera una contraseña nueva.
 * Una persona puede tener varios roles a la vez y sus permisos se suman (D-63).
 * Nadie puede quitarse a sí mismo el acceso ni tocar a un superadministrador sin serlo.
 */
class UpdateUserAccess
{
    /** @param  string|list<string>  $roles */
    public function handle(User $user, string|array $roles, bool $isActive, User $by, ?int $supplierId = null, ?string $phone = null): User
    {
        $this->authorize($user, $by);
        $roles = CreateUserAccount::normalizeRoles($roles, $by);
        $isSupplier = in_array('supplier', $roles, true);

        $keepsPanel = array_filter($roles, fn (string $role) => Permissions::isStaffRole($role)) !== [];

        if ($user->is($by) && (! $isActive || ! $keepsPanel)) {
            throw new AccessRuleException('No puedes desactivarte ni quitarte el acceso al panel a ti mismo.');
        }

        if ($user->hasRole(Permissions::SUPER_ADMIN) && ! in_array(Permissions::SUPER_ADMIN, $roles, true) && $user->is($by)) {
            throw new AccessRuleException('No puedes quitarte a ti mismo el rol de superadministrador.');
        }

        if ($isSupplier) {
            CreateUserAccount::assertSupplier($supplierId);
        }

        $normalizedPhone = $user->getAttributes()['phone'] ?? null;

        if ($phone !== null && trim($phone) !== '') {
            $normalizedPhone = CheckoutData::normalizePhone($phone);

            if ($normalizedPhone === null) {
                throw new AccessRuleException('Escribe un celular colombiano válido.');
            }
        }

        if (in_array('seller', $roles, true) && blank($normalizedPhone)) {
            throw new AccessRuleException('El vendedor necesita un celular: escríbelo en «Celular».');
        }

        if (in_array('customer', $roles, true) && $user->customer_id === null) {
            throw new AccessRuleException('El rol Cliente se crea cuando la persona se registra en la tienda.');
        }

        return DB::transaction(function () use ($user, $roles, $isActive, $isSupplier, $supplierId, $normalizedPhone): User {
            $user->forceFill([
                'is_active' => $isActive,
                'phone' => $normalizedPhone,
                'supplier_id' => $isSupplier ? $supplierId : null,
            ])->save();
            $user->syncRoles($roles);

            return $user;
        });
    }

    /** Genera una contraseña nueva y la devuelve (se muestra una sola vez). */
    public function resetPassword(User $user, User $by): string
    {
        $this->authorize($user, $by);

        $password = Str::password(14, symbols: false);
        $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

        return $password;
    }

    private function authorize(User $user, User $by): void
    {
        if (! $by->can('users.manage')) {
            throw new AccessRuleException('No tienes permiso para administrar usuarios.');
        }

        if ($user->hasRole(Permissions::SUPER_ADMIN) && ! $by->hasRole(Permissions::SUPER_ADMIN)) {
            throw new AccessRuleException('Solo un superadministrador puede modificar a otro superadministrador.');
        }
    }
}
