<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductReaction;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProductReaction>
 */
class ProductReactionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'product_id' => Product::factory(),
            'kind' => ProductReaction::LIKE,
            'owner_key' => 'd:'.Str::random(40),
        ];
    }
}
