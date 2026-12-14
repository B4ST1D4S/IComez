<?php

namespace Database\Factories;

use App\Models\StoreEntry;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StoreEntry>
 */
class StoreEntryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'visited_on' => now('America/Bogota')->toDateString(),
            'visitor_hash' => Str::lower(Str::random(32)),
            'landing_path' => '/',
            'pages' => 1,
            'source' => null,
            'is_mobile' => false,
            'started_at' => now(),
            'last_seen_at' => now(),
        ];
    }

    /** Llegó por el enlace de un vendedor. */
    public function fromSeller(int $sellerId): static
    {
        return $this->state(fn () => ['seller_id' => $sellerId]);
    }
}
