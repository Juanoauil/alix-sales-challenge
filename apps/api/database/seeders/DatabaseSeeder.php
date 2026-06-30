<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * Order matters: User → Client → Product → Service → Sale (FK chain).
     */
    public function run(): void
    {
        // Idempotent guard: skip if already seeded (entrypoint runs this on every boot).
        if (User::count() > 0) {
            return;
        }

        $this->call([
            UserSeeder::class,
            ClientSeeder::class,
            ProductSeeder::class,
            ServiceSeeder::class,
            SaleSeeder::class,
        ]);
    }
}
