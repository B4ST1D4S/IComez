<?php

namespace Database\Factories;

use App\Enums\AvailabilityStatus;
use App\Enums\CostBasis;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\SupplierOffer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SupplierOffer> */
class SupplierOfferFactory extends Factory
{
    public function definition(): array
    {
        return [
            'supplier_id' => Supplier::factory(),
            'product_variant_id' => ProductVariant::factory(),
            'cost' => 100000,
            'cost_tax_rate' => 0,
            'cost_basis' => CostBasis::Unit,
            'units_per_basis' => 1,
            'inbound_cost' => 0,
            'availability_status' => AvailabilityStatus::ReportedAvailable,
            'availability_updated_at' => now(),
            'is_active' => true,
        ];
    }
}
