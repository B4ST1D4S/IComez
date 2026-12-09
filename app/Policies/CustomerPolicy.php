<?php

namespace App\Policies;

use App\Models\User;

/**
 * Clientes: datos personales protegidos (Ley 1581). Se ven con orders.view;
 * se editan con orders.manage; no se eliminan desde el panel.
 */
class CustomerPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'orders';
    }

    protected function writePermission(string $action): string
    {
        return 'orders.manage';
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
