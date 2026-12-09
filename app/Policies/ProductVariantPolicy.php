<?php

namespace App\Policies;

use App\Models\User;

/** Las variantes se gestionan con los permisos de productos. */
class ProductVariantPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'products';
    }

    public function create(User $user): bool
    {
        return $user->can('products.update');
    }

    public function delete(User $user, mixed $record = null): bool
    {
        return $user->can('products.update') && ($record === null || ! $record->is_default);
    }
}
