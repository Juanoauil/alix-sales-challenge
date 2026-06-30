<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    /**
     * Representative Argentine grocery/commerce product names for test data.
     * Tests check shape (id, name, price, stock), NOT specific product names.
     */
    private const ARG_PRODUCT_NAMES = [
        'Yerba Mate La Merced 500g',
        'Aceite Cocinero Girasol 900ml',
        'Fideos Matarazzo Spaghetti 500g',
        'Café Cabrales Torrado 250g',
        'Dulce de Leche La Serenísima 400g',
        'Galletitas Bagley Surtido 400g',
        'Vino Malbec Trapiche 750ml',
        'Harina 000 Pureza 1kg',
        'Azúcar Ledesma 1kg',
        'Salsa de Tomate Arcor 340g',
    ];

    /**
     * Define the model's default state.
     * Price constrained to USD-realistic range ($1–$200) for a typical retail product.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name'        => fake()->randomElement(self::ARG_PRODUCT_NAMES),
            'description' => fake()->boolean(50) ? fake()->sentence() : null,
            'price'       => fake()->randomFloat(2, 1, 200),
            'stock'       => fake()->numberBetween(0, 100),
        ];
    }
}
