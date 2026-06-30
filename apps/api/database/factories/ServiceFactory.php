<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Service>
 */
class ServiceFactory extends Factory
{
    /**
     * Define the model's default state.
     * Note: required_product_id is NOT Faker-generated here.
     * Callers (Seeder, tests) must set it explicitly — either a valid Product id or null.
     * This keeps the factory pure and avoids implicit FK resolution.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name'                => fake()->words(3, true),
            'description'         => fake()->boolean(50) ? fake()->sentence() : null,
            'price'               => fake()->randomFloat(2, 1, 999),
            'required_product_id' => null,
        ];
    }
}
