<?php

namespace Database\Factories;

use App\Models\CatalogSource;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CatalogSource> */
class CatalogSourceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory()->state(['catalog_access_authorized_at' => now()]),
            'url' => 'https://vercatalogo.com/catalogo-prueba-'.fake()->unique()->numberBetween(1, 99999),
            'price_field' => 'pcia',
            'cost_tax_rate' => '19',
            'sync_interval_minutes' => 120,
            'is_active' => true,
        ];
    }
}
