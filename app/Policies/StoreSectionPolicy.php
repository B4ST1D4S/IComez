<?php

namespace App\Policies;

/**
 * Secciones del inicio de la tienda (ADR-015): todo con storefront.manage.
 */
class StoreSectionPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'storefront';
    }

    protected function viewPermission(): string
    {
        return 'storefront.manage';
    }

    protected function writePermission(string $action): string
    {
        return 'storefront.manage';
    }
}
