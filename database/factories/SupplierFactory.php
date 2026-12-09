<?php

namespace Database\Factories;

use App\Enums\PaymentTerms;
use App\Enums\SupplierStatus;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Supplier> Datos de prueba: nunca representan proveedores reales. */
class SupplierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => '[PRUEBA] '.fake()->company(),
            'status' => SupplierStatus::Active,
            'city' => 'Cali',
            'payment_terms' => PaymentTerms::OnPickup,
        ];
    }
}
