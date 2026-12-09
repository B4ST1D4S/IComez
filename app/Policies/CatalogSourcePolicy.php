<?php

namespace App\Policies;

/**
 * Fuentes de catálogo de proveedores (ADR-010): todo con catalog_sync.manage.
 */
class CatalogSourcePolicy extends PermissionPolicy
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
}
