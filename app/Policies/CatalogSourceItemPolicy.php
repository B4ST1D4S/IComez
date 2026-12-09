<?php

namespace App\Policies;

use App\Models\User;

/**
 * Productos publicados por el proveedor (ADR-016): solo lectura e importación, con
 * catalog_sync.manage. Los llena la sincronización.
 */
class CatalogSourceItemPolicy extends CatalogChangePolicy
{
    public function update(User $user, mixed $record = null): bool
    {
        return false;
    }
}
