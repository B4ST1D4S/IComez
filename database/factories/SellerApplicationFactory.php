<?php

namespace Database\Factories;

use App\Models\SellerApplication;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SellerApplication> */
class SellerApplicationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '573'.fake()->numerify('#########'),
            'email' => fake()->unique()->safeEmail(),
            'city' => 'Cali',
            'sales_channels' => 'Instagram y WhatsApp',
            'data_consent_at' => now(),
            'data_consent_version' => config('icomez.privacy_policy_version'),
        ];
    }
}
