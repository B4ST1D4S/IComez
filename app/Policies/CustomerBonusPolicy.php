<?php

namespace App\Policies;

use App\Models\User;

/**
 * Bonos de descuento (D-55): se ven con «Ver pedidos y clientes» y se dan o anulan con
 * «bonuses.manage» (Administrador). Nunca se eliminan: queda el historial.
 */
class CustomerBonusPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'bonuses';
    }

    protected function viewPermission(): string
    {
        return 'orders.view';
    }

    protected function writePermission(string $action): string
    {
        return 'bonuses.manage';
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
