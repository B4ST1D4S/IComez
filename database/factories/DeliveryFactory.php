<?php

namespace Database\Factories;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Delivery> */
class DeliveryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'courier_id' => User::factory(),
            'status' => DeliveryStatus::Assigned,
        ];
    }

    /** Mensajero en ruta, salió hace 10 minutos con 30 minutos estimados. */
    public function onRoute(): static
    {
        return $this->state(fn () => [
            'status' => DeliveryStatus::OnRoute,
            'started_at' => now()->subMinutes(10),
            'estimated_minutes' => 30,
        ]);
    }
}
