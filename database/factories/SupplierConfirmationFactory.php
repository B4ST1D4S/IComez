<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\Supplier;
use App\Models\SupplierConfirmation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SupplierConfirmation>
 */
class SupplierConfirmationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'supplier_id' => Supplier::factory(),
            'token' => Str::random(64),
            'items' => [],
            'requested_at' => now(),
            'expires_at' => now()->addDay(),
        ];
    }
}
