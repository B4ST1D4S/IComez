<?php

namespace App\Policies;

/**
 * Lotes del stock propio: los ve quien ve productos y los registra quien mueve inventario.
 */
class InventoryLotPolicy extends PermissionPolicy
{
    protected function module(): string
    {
        return 'inventory';
    }

    protected function viewPermission(): string
    {
        return 'products.view';
    }

    protected function writePermission(string $action): string
    {
        return 'inventory.adjust';
    }
}
