<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\ShippingZone;
use App\Support\CurrentOrganization;
use Illuminate\Database\Seeder;

/**
 * Zonas de entrega iniciales (D-17: Cali y alrededores). Se crean INACTIVAS y sin
 * tarifa: IComez define el costo y las activa desde el panel. Solo si no hay zonas.
 */
class ShippingZoneSeeder extends Seeder
{
    private const INITIAL = ['Cali', 'Jamundí', 'Yumbo', 'Palmira', 'Candelaria'];

    public function run(): void
    {
        $organization = Organization::query()->where('slug', config('icomez.storefront_organization'))->firstOrFail();
        app(CurrentOrganization::class)->set($organization);

        if (ShippingZone::query()->exists()) {
            return;
        }

        foreach (self::INITIAL as $index => $name) {
            ShippingZone::query()->create([
                'name' => $name,
                'fee' => 0,
                'is_active' => false,
                'sort_order' => $index,
            ]);
        }
    }
}
