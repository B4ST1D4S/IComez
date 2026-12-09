<?php

namespace App\Policies;

use App\Models\User;

class CategoryPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'categories';
    }

    protected function writePermission(string $action): string
    {
        return 'categories.manage';
    }

    /** No se elimina una categoría con productos o subcategorías: se desactiva. */
    public function delete(User $user, mixed $record = null): bool
    {
        return $user->can('categories.manage')
            && ($record === null || (! $record->products()->exists() && ! $record->children()->exists()));
    }
}
