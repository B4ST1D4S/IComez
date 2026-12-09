<?php

namespace Database\Factories;

use App\Enums\CatalogChangeType;
use App\Models\CatalogChange;
use App\Models\CatalogSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CatalogChange>
 */
class CatalogChangeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'catalog_source_id' => CatalogSource::factory(),
            'type' => CatalogChangeType::CostUp,
            'external_id' => (string) fake()->unique()->numberBetween(1000, 999999),
            'external_name' => fake()->words(3, true),
            'external_category' => 'TECNOLOGIA',
            'old_cost' => 10_000,
            'new_cost' => 12_000,
        ];
    }
}
