<?php

namespace App\Policies;

use App\Models\User;

/**
 * Guías de proveedores (D-36): verlas exige orders.view y moverlas orders.logistics. Nacen con
 * el pedido; nadie las crea ni las borra a mano (se cancelan con nota).
 */
class SupplierDispatchPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'orders';
    }

    protected function viewPermission(): string
    {
        return 'orders.view';
    }

    protected function writePermission(string $action): string
    {
        return 'orders.logistics';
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
