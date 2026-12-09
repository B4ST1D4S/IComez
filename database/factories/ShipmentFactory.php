<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shipment>
 */
class ShipmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'kind' => 'outbound',
            'carrier' => 'Servientrega',
            'tracking_number' => (string) fake()->unique()->numberBetween(10_000_000, 99_999_999),
            'guide_path' => 'shipping-guides/guia.jpg',
            'shipped_at' => now(),
        ];
    }
}
