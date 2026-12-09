<?php

namespace App\Policies;

use App\Models\User;

/**
 * Solicitudes de vendedores: se revisan con users.manage. Llegan solo desde la tienda.
 */
class SellerApplicationPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'users';
    }

    protected function viewPermission(): string
    {
        return 'users.manage';
    }

    protected function writePermission(string $action): string
    {
        return 'users.manage';
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user, mixed $record = null): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
