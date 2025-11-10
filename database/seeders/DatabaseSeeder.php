<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@ggcinema.com',
            'password' => bcrypt('admin123'),
            'role' => 'admin',
        ]);

        User::factory()->create([
            'name' => 'Cashier User',
            'email' => 'cashier@ggcinema.com',
            'password' => bcrypt('cashier123'),
            'role' => 'cashier',
        ]);

        User::create([
            'name' => 'Owner Bioskop',
            'email' => 'owner@bioskop.com',
            'password' => bcrypt('knptuhkirakira'),
            'role' => 'owner',
            'email_verified_at' => now(),
        ]);
}
}
