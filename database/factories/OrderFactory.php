<?php

namespace Database\Factories;

use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Pedido sin líneas, útil para probar estados y pagos. Para pedidos completos usa PlaceOrder.
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'status' => OrderStatus::Pending,
            'payment_method' => PaymentMethod::BankTransfer,
            'customer_name' => fake()->name(),
            'customer_phone' => '573'.fake()->numerify('#########'),
            'shipping_zone_name' => 'Cali',
            'address' => fake()->streetAddress(),
            'subtotal' => 100_000,
            'shipping_fee' => 0,
            'total' => 100_000,
            'tracking_token' => Str::random(48),
            'placed_at' => now(),
        ];
    }

    public function status(OrderStatus $status, LogisticsStatus $logistics = LogisticsStatus::PendingDispatch): static
    {
        return $this->state(['status' => $status, 'logistics_status' => $logistics]);
    }
}
