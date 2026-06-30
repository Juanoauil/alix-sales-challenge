<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\SaleItem>
 *
 * sale_id is always required — callers MUST pass it explicitly.
 * All other attributes can be overridden in tests.
 */
class SaleItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sale_id'    => null,       // REQUIRED — always passed by caller
            'product_id' => 1,
            'service_id' => null,
            'item_name'  => 'Test Product',
            'quantity'   => 1,
            'unit_price' => '10.00',
            'subtotal'   => '10.00',
        ];
    }
}
