<?php

namespace App\Policies;

use App\Models\User;

class ProductPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'products';
    }

    /** Eliminar solo se permite para productos nunca publicados; lo normal es archivar. */
    public function delete(User $user, mixed $record = null): bool
    {
        return $user->can('products.delete') && ($record === null || $record->published_at === null);
    }
}
