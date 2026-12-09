<?php

namespace App\Policies;

use App\Models\Delivery;
use App\Models\User;

/**
 * Entregas locales (ADR-014): el personal las ve con orders.view y las asigna con
 * orders.logistics; el mensajero solo ve y actualiza las suyas (desde su portal, con las
 * acciones de App\Domain\Deliveries). No se eliminan: son la prueba de entrega.
 */
class DeliveryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('orders.view') || $user->portal() === 'courier';
    }

    public function view(User $user, Delivery $delivery): bool
    {
        return $user->can('orders.view') || $this->isAssignedCourier($user, $delivery);
    }

    public function create(User $user): bool
    {
        return $user->can('orders.logistics');
    }

    public function update(User $user, Delivery $delivery): bool
    {
        return $user->can('orders.logistics') || $this->isAssignedCourier($user, $delivery);
    }

    public function delete(User $user, Delivery $delivery): bool
    {
        return false;
    }

    public function restore(User $user, Delivery $delivery): bool
    {
        return false;
    }

    public function forceDelete(User $user, Delivery $delivery): bool
    {
        return false;
    }

    private function isAssignedCourier(User $user, Delivery $delivery): bool
    {
        return $user->portal() === 'courier' && $delivery->courier_id === $user->id;
    }
}
