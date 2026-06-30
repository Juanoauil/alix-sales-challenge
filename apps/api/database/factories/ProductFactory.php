<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name'        => fake()->words(3, true),
            'description' => fake()->boolean(50) ? fake()->sentence() : null,
            'price'       => fake()->randomFloat(2, 1, 999),
            'stock'       => fake()->numberBetween(0, 100),
        ];
    }
}
