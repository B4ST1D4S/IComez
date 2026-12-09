<?php

namespace Database\Factories;

use App\Enums\StoreSectionType;
use App\Models\StoreSection;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StoreSection> */
class StoreSectionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => StoreSectionType::NewArrivals,
            'item_limit' => 8,
            'is_active' => true,
            'sort_order' => 0,
        ];
    }

    /** Banner de promoción con título y botón. */
    public function banner(string $title = 'Envío gratis este fin de semana'): static
    {
        return $this->state(fn () => ['type' => StoreSectionType::Banner, 'title' => $title, 'button_label' => 'Ver promociones', 'button_url' => '/tienda']);
    }
}
