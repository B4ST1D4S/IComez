<?php

namespace Database\Seeders;

use App\Models\Organization;
use Illuminate\Database\Seeder;

/**
 * Crea la organización IComez si no existe. La configuración comercial (IVA, margen,
 * redondeo, pasarela) queda sin definir a propósito: la decide el negocio en el panel.
 */
class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        Organization::query()->firstOrCreate(
            ['slug' => config('icomez.storefront_organization')],
            ['name' => 'IComez', 'city' => 'Cali'],
        );
    }
}
