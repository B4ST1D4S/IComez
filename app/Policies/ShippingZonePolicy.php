<?php

namespace App\Policies;

/**
 * Zonas y tarifas de envío (D-17): todo con shipping.manage.
 */
class ShippingZonePolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'shipping';
    }

    protected function viewPermission(): string
    {
        return 'shipping.manage';
    }

    protected function writePermission(string $action): string
    {
        return 'shipping.manage';
    }
}
