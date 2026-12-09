<?php

namespace App\Policies;

/**
 * Las ofertas contienen costos confidenciales (regla 17): verlas exige "offers.view_costs".
 */
class SupplierOfferPolicy extends PermissionPolicy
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
