<?php

namespace Database\Factories;

use App\Models\CatalogSource;
use App\Models\CatalogSourceItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogSourceItem>
 */
class CatalogSourceItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'catalog_source_id' => CatalogSource::factory(),
            'external_id' => (string) fake()->unique()->numberBetween(1000, 999999),
            'name' => mb_strtoupper(fake()->words(3, true)),
            'external_category' => 'HOGAR',
            'unit_cost' => fake()->numberBetween(5_000, 80_000),
            'image_urls' => [],
            'is_visible' => true,
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ];
    }
}
