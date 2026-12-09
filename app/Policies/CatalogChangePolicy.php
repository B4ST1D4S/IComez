<?php

namespace App\Policies;

use App\Models\User;

/**
 * Novedades de la sincronización (ADR-016): las ve y revisa quien gestiona la
 * sincronización. Se crean solas: nadie las crea ni las borra a mano.
 */
class CatalogChangePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'catalog_sync';
    }

    protected function viewPermission(): string
    {
        return 'catalog_sync.manage';
    }

    protected function writePermission(string $action): string
    {
        return 'catalog_sync.manage';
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
