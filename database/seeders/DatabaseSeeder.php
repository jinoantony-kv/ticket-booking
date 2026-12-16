<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // User::factory()->create([
        //     'name' => 'Jino Antony',
        //     'email' => 'jino@example.com',
        //     'password' => bcrypt('Secret@123'),
        // ]);

        User::factory()->create([
            'name' => 'Steve Rogers',
            'email' => 'steve@example.com',
            'password' => bcrypt('Secret@123'),
        ]);
    }
}
