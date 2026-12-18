<?php

use App\Models\Event;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('it seeds bookable demo data and can run twice', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(User::count())->toBe(4)
        ->and(Event::count())->toBe(16)
        ->and(Event::whereColumn('available_seats', '!=', 'capacity')->count())->toBe(0)
        ->and(Event::where('is_published', true)->get()->every->isBookable())->toBeTrue();

    $this->postJson('/api/login', ['email' => 'alice@example.com', 'password' => DemoSeeder::PASSWORD])
        ->assertOk()
        ->assertJsonStructure(['token']);
});
