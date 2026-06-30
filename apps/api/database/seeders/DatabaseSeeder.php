<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\SaleSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Admin user (auth-sanctum) — must remain first
        User::factory()->create([
            'name' => 'Alix Admin',
            'email' => 'admin@alix.com',
            'password' => Hash::make('password'),
        ]);

        // Entity seeders — strict order: Clients → Products → Services → Sales (FK dependency)
        $this->call([
            ClientSeeder::class,
            ProductSeeder::class,
            ServiceSeeder::class,
            SaleSeeder::class,
        ]);
    }
}
