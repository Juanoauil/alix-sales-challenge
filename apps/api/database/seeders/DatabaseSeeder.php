<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * Order matters: User → Client → Product → Service → Sale (FK chain).
     */
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            ClientSeeder::class,
            ProductSeeder::class,
            ServiceSeeder::class,
            SaleSeeder::class,
        ]);
    }
}
