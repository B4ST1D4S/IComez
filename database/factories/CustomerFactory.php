<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Customer> */
class CustomerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '573'.fake()->unique()->numerify('#########'),
            'email' => fake()->safeEmail(),
            'data_consent_at' => now(),
            'data_consent_version' => config('icomez.privacy_policy_version'),
        ];
    }
}
