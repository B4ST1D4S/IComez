<?php

namespace App\Policies;

use App\Models\User;

/**
 * Pagos: se ven con orders.view, se registran con payments.register y se revisan
 * con payments.approve (en App\Domain\Orders\Actions\ReviewPayment). No se editan ni eliminan.
 */
class PaymentPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'orders';
    }

    public function create(User $user): bool
    {
        return $user->can('payments.register');
    }

    public function update(User $user, mixed $record = null): bool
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
