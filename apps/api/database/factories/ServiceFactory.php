<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Service>
 */
class ServiceFactory extends Factory
{
    /**
     * Representative Argentine service names for test data.
     * Tests check shape (id, name, price, required_product_id), NOT specific names.
     */
    private const ARG_SERVICE_NAMES = [
        'Delivery a domicilio',
        'Armado de canasta de regalo',
        'Empaque para regalo',
        'Asesoramiento de productos',
        'Instalación de exhibidor',
        'Pack degustación de mate',
        'Cena maridada con vino',
        'Taller de pastelería',
        'Catering empresa',
        'Endulzado para evento',
    ];

    /**
     * Define the model's default state.
     * required_product_id defaults to a new Product created via factory — services
     * are mandatorily tied to a product. Tests may override with `->create(['required_product_id' => $existingId])`.
     * Price range $5–$500 is USD-realistic for services.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name'                => fake()->randomElement(self::ARG_SERVICE_NAMES),
            'description'         => fake()->boolean(50) ? fake()->sentence() : null,
            'price'               => fake()->randomFloat(2, 5, 500),
            'required_product_id' => Product::factory(),
        ];
    }
}
