<?php

namespace Database\Factories;

use App\Enums\StoreTheme;
use App\Models\Organization;
use App\Models\StoreThemeVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoreThemeVersion>
 */
class StoreThemeVersionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'theme' => fake()->randomElement(StoreTheme::cases()),
            'theme_version' => StoreTheme::VERSION,
            'status' => StoreThemeVersion::DRAFT,
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => ['status' => StoreThemeVersion::PUBLISHED, 'published_at' => now()]);
    }
}
