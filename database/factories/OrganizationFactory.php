<?php

namespace Database\Factories;

use App\Enums\PriceRounding;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Organization> */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'city' => 'Cali',
            'is_vat_responsible' => false,
            'price_rounding' => PriceRounding::None,
            'payment_fee_percent' => 0,
            'payment_fee_fixed' => 0,
            'packaging_cost' => 0,
            'other_cost_percent' => 0,
        ];
    }

    /** Organización sin la decisión de IVA tomada (estado real al iniciar). */
    public function withoutTaxConfiguration(): static
    {
        return $this->state(['is_vat_responsible' => null]);
    }
}
