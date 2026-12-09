<?php

namespace App\Policies;

use App\Models\User;

/**
 * Pedidos: se ven con orders.view. Sus estados solo cambian con las acciones de
 * App\Domain\Orders (cada una valida su permiso). Desde el panel se registran pedidos de
 * WhatsApp, redes o venta directa con orders.create. No se eliminan nunca (conservan el
 * historial comercial).
 */
class OrderPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'orders';
    }

    protected function writePermission(string $action): string
    {
        return 'orders.manage';
    }

    public function create(User $user): bool
    {
        return $user->can('orders.create');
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
