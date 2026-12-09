<?php

namespace App\Policies;

use App\Models\User;

/**
 * Comisiones de vendedores (ADR-017): verlas y pagarlas exige commissions.manage.
 * Nacen y cambian con el pedido; nadie las crea ni las borra a mano.
 */
class SellerCommissionPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'commissions';
    }

    protected function viewPermission(): string
    {
        return 'commissions.manage';
    }

    protected function writePermission(string $action): string
    {
        return 'commissions.manage';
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
