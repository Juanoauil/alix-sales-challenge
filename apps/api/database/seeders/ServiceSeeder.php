<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Service;
use Illuminate\Database\Seeder;

class ServiceSeeder extends Seeder
{
    public function run(): void
    {
        // 5 standalone services — no required product
        Service::factory()->count(5)->create(['required_product_id' => null]);

        // 5 services each linked to a random existing Product
        $productIds = Product::pluck('id')->toArray();

        for ($i = 0; $i < 5; $i++) {
            Service::factory()->create([
                'required_product_id' => $productIds[array_rand($productIds)],
            ]);
        }
    }
}
