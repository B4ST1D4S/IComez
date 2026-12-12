<?php

namespace Database\Factories;

use App\Enums\DocumentType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Vendedor que ya completó «Mis datos» (documento, celulares y dirección).
     */
    public function sellerProfileCompleted(): static
    {
        return $this->state(fn (array $attributes) => [
            'phone' => $attributes['phone'] ?? '573001234567',
            'document_type' => DocumentType::CitizenId,
            'document_number' => (string) fake()->numberBetween(10_000_000, 1_199_999_999),
            'address' => fake()->streetAddress(),
            'profile_completed_at' => now(),
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
