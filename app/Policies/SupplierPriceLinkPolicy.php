<?php

namespace App\Policies;

/**
 * Enlaces para que el proveedor registre sus costos: los ve quien ve costos y los crea
 * quien administra las ofertas de proveedores.
 */
class SupplierPriceLinkPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'offers';
    }

    protected function viewPermission(): string
    {
        return 'offers.view_costs';
    }

    protected function writePermission(string $action): string
    {
        return 'offers.manage';
    }
}
