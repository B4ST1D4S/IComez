<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\SupplierDispatchStatus;
use App\Models\Order;
use App\Models\Supplier;
use App\Models\SupplierDispatch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupplierDispatch>
 */
class SupplierDispatchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'supplier_id' => Supplier::factory(),
            'payment_method' => PaymentMethod::CashOnDelivery,
            'items' => [['order_item_id' => 0, 'product_id' => null, 'reference' => 'BSB-544', 'name' => 'Termo BSB-544', 'quantity' => 1, 'unit_price' => 29_000, 'line_total' => 29_000, 'unit_cost' => 12_500]],
            'city' => 'Cali',
            'customer_name' => fake()->name(),
            'customer_phone' => '573001112233',
            'address' => 'Calle 5 # 10-20',
            'neighborhood' => 'San Fernando',
            'company_name' => 'IComez',
            'company_phone' => '573001234567',
            'amount_to_collect' => 29_000,
            'products_cost' => 12_500,
            'delivery_fee' => 6_000,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (SupplierDispatch $dispatch): void {
            $dispatch->status ??= SupplierDispatchStatus::Pending;
        });
    }

    /** En un estado concreto (sin pasar por el flujo). */
    public function status(SupplierDispatchStatus $status): static
    {
        return $this->afterMaking(fn (SupplierDispatch $dispatch) => $dispatch->status = $status);
    }
}
