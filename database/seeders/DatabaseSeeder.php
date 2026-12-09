<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Datos base, seguros para producción e idempotentes. No crea usuarios ni datos ficticios:
 * el primer usuario se crea con `php artisan icomez:create-admin`.
 * Datos de demostración (solo local): `php artisan icomez:demo-catalog` (y `--remove` para borrarlos).
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            OrganizationSeeder::class,
            RolesAndPermissionsSeeder::class,
            CategorySeeder::class,
            ShippingZoneSeeder::class,
        ]);
    }
}
