<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<Sale>
 *
 * Provides safe defaults only. Tests always pass explicit attribute overrides
 * (client_id, sale_date, daily_sequence, total) for clarity and correctness.
 */
class SaleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => 1, // tests always override with explicit client
            'sale_date' => Carbon::today()->format('Y-m-d'),
            'daily_sequence' => 1,
            'total' => '0.00',
        ];
    }
}
