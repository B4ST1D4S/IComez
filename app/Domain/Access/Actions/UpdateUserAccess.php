<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\AccessRuleException;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cambia rol, proveedor y estado de un usuario, o le genera una contraseña nueva.
 * Nadie puede quitarse a sí mismo el acceso ni tocar a un superadministrador sin serlo.
 */
class UpdateUserAccess
{
    public function handle(User $user, string $role, bool $isActive, User $by, ?int $supplierId = null): User
    {
        $this->authorize($user, $by);
        CreateUserAccount::assertCanAssignRole($role, $by);

        if ($user->is($by) && (! $isActive || ! Permissions::isStaffRole($role))) {
            throw new AccessRuleException('No puedes desactivarte ni quitarte el acceso al panel a ti mismo.');
        }

        if ($role === 'supplier' && ($supplierId === null || ! Supplier::query()->whereKey($supplierId)->exists())) {
            throw new AccessRuleException('Elige el proveedor al que pertenece el usuario.');
        }

        return DB::transaction(function () use ($user, $role, $isActive, $supplierId): User {
            $user->forceFill([
                'is_active' => $isActive,
                'supplier_id' => $role === 'supplier' ? $supplierId : null,
            ])->save();
            $user->syncRoles([$role]);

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
