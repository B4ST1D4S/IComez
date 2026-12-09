<?php

namespace Database\Factories;

use App\Models\ShippingZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ShippingZone> */
class ShippingZoneFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['Cali', 'Jamundí', 'Yumbo', 'Palmira', 'Candelaria', 'Dagua', 'Florida', 'Pradera']),
            'fee' => 8_000,
            'delivery_estimate' => '24 a 48 horas',
            'allows_cash_on_delivery' => true,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
