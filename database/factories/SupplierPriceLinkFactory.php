<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\SupplierPriceLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SupplierPriceLink> */
class SupplierPriceLinkFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'expires_at' => now()->addDays(SupplierPriceLink::DAYS),
        ];
    }

    public function expired(): static
    {
        return $this->state(['expires_at' => now()->subMinute()]);
    }
}
