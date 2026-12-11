<?php

namespace Database\Factories;

use App\Models\InventoryLot;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<InventoryLot> */
class InventoryLotFactory extends Factory
{
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 50);

        return [
            'product_variant_id' => ProductVariant::factory(),
            'code' => 'L'.fake()->unique()->numerify('######'),
            'received_on' => now()->toDateString(),
            'quantity_received' => $quantity,
            'quantity_available' => $quantity,
            'unit_cost' => fake()->numberBetween(1_000, 100_000),
        ];
    }

    public function expiringOn(string $date): static
    {
        return $this->state(['expires_on' => $date]);
    }
}
