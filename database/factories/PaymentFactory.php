<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'method' => PaymentMethod::BankTransfer,
            'amount' => 50_000,
            'reference' => 'TRX-'.fake()->numerify('######'),
            'paid_at' => now(),
        ];
    }
}
