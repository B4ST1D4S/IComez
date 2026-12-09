<?php

namespace Database\Seeders;

use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Sincroniza roles y permisos con App\Support\Permissions. Es idempotente:
 * se puede ejecutar en producción tras cada despliegue.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (array_keys(Permissions::ALL) as $name) {
            Permission::findOrCreate($name, 'web');
        }

        Role::findOrCreate(Permissions::SUPER_ADMIN, 'web');

        // Roles de portal: sin permisos del panel.
        foreach (array_keys(Permissions::PORTAL_ROLES) as $name) {
            Role::findOrCreate($name, 'web')->syncPermissions([]);
        }

        foreach (Permissions::ROLES as $name => $definition) {
            $role = Role::findOrCreate($name, 'web');
            $permissions = $definition['permissions'] === ['*'] ? array_keys(Permissions::ALL) : $definition['permissions'];
            $role->syncPermissions($permissions);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
