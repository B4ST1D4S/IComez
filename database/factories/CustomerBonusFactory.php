<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\CustomerBonus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerBonus>
 */
class CustomerBonusFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'amount' => 10_000,
            'min_purchase' => null,
            'expires_at' => null,
            'reason' => 'Bono de prueba',
        ];
    }
}
