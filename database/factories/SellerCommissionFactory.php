<?php

namespace Database\Factories;

use App\Enums\CommissionStatus;
use App\Models\Order;
use App\Models\SellerCommission;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SellerCommission>
 */
class SellerCommissionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'seller_id' => User::factory(),
            'status' => CommissionStatus::Pending,
            'rate' => '10.0000',
        ];
    }

    public function earned(int $amount = 10_000): static
    {
        return $this->state(fn () => ['status' => CommissionStatus::Earned, 'base_amount' => $amount * 10, 'amount' => $amount, 'earned_at' => now()]);
    }
}
