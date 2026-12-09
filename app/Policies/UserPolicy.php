<?php

namespace App\Policies;

use App\Models\User;

/**
 * Usuarios (personal y portales): todo con users.manage. Los usuarios no se eliminan
 * (se desactivan) para conservar el historial; las reglas finas están en App\Domain\Access.
 */
class UserPolicy extends PermissionPolicy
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

    public function delete(User $user, mixed $record = null): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
