<?php

namespace Database\Factories;

use App\Models\ShippingZone;
use App\Models\Supplier;
use App\Models\SupplierZoneFee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierZoneFee>
 */
class SupplierZoneFeeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'shipping_zone_id' => ShippingZone::factory(),
            'fee' => 12_000,
        ];
    }
}
