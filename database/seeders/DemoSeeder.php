<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo users and events for the /playground page. Safe to run repeatedly.
 * Does not use WithoutModelEvents: the Event creating hook sets available_seats.
 */
class DemoSeeder extends Seeder
{
    public const string PASSWORD = 'password';

    public function run(): void
    {
        $users = collect([
            ['name' => 'Ada Admin', 'email' => 'admin@example.com', 'role' => UserRole::Admin],
            ['name' => 'Olive Organizer', 'email' => 'organizer@example.com', 'role' => UserRole::Organizer],
            ['name' => 'Alice Attendee', 'email' => 'alice@example.com', 'role' => UserRole::Attendee],
            ['name' => 'Bob Attendee', 'email' => 'bob@example.com', 'role' => UserRole::Attendee],
        ])->mapWithKeys(fn (array $user) => [
            $user['email'] => User::query()->updateOrCreate(
                ['email' => $user['email']],
                [...$user, 'password' => self::PASSWORD, 'email_verified_at' => now()],
            ),
        ]);

        $organizer = $users['organizer@example.com'];

        $events = [
            ['title' => 'Indie Rock Night', 'venue' => 'Blue Room, Kochi', 'days' => 14, 'capacity' => 100, 'price' => 25, 'is_published' => true],
            ['title' => 'Tech Talks Meetup', 'venue' => 'Hub 9, Bengaluru', 'days' => 21, 'capacity' => 40, 'price' => 0, 'is_published' => true],
            ['title' => 'Intimate Jazz Session (3 seats)', 'venue' => 'Cellar Bar, Mumbai', 'days' => 10, 'capacity' => 3, 'price' => 60, 'is_published' => true],
            ['title' => 'Stand-up Comedy Preview (unpublished)', 'venue' => 'Laugh Lab, Chennai', 'days' => 30, 'capacity' => 80, 'price' => 15, 'is_published' => false],
            // More published events so the public listing has something to filter and page through.
            ['title' => 'Carnatic Classical Evening', 'venue' => 'Music Academy, Chennai', 'days' => 5, 'capacity' => 200, 'price' => 40, 'is_published' => true],
            ['title' => 'Startup Pitch Night', 'venue' => 'Hub 9, Bengaluru', 'days' => 7, 'capacity' => 60, 'price' => 0, 'is_published' => true],
            ['title' => 'Electronic Rooftop Party', 'venue' => 'Skyline Terrace, Mumbai', 'days' => 12, 'capacity' => 150, 'price' => 35, 'is_published' => true],
            ['title' => 'Kathakali Performance', 'venue' => 'Kerala Kalamandalam, Thrissur', 'days' => 16, 'capacity' => 120, 'price' => 20, 'is_published' => true],
            ['title' => 'Open Mic Poetry', 'venue' => 'Blue Room, Kochi', 'days' => 18, 'capacity' => 30, 'price' => 5, 'is_published' => true],
            ['title' => 'Laravel Workshop', 'venue' => 'Hub 9, Bengaluru', 'days' => 25, 'capacity' => 25, 'price' => 50, 'is_published' => true],
            ['title' => 'Bollywood Retro Night', 'venue' => 'Cellar Bar, Mumbai', 'days' => 28, 'capacity' => 90, 'price' => 30, 'is_published' => true],
            ['title' => 'Indie Film Screening', 'venue' => 'Film Club, Chennai', 'days' => 33, 'capacity' => 70, 'price' => 12, 'is_published' => true],
            ['title' => 'Sufi Music Night', 'venue' => 'Old Fort Amphitheatre, Kochi', 'days' => 40, 'capacity' => 300, 'price' => 45, 'is_published' => true],
            ['title' => 'Board Game Marathon', 'venue' => 'Dice Den, Bengaluru', 'days' => 45, 'capacity' => 40, 'price' => 8, 'is_published' => true],
            ['title' => 'Photography Walk', 'venue' => 'Fort Kochi Beach, Kochi', 'days' => 50, 'capacity' => 20, 'price' => 0, 'is_published' => true],
            ['title' => 'Symphony Under the Stars', 'venue' => 'NCPA, Mumbai', 'days' => 60, 'capacity' => 500, 'price' => 75, 'is_published' => true],
        ];

        foreach ($events as $event) {
            Event::query()->firstOrCreate(
                ['title' => $event['title'], 'created_by' => $organizer->id],
                [
                    'venue' => $event['venue'],
                    'date' => now()->addDays($event['days'])->setTime(19, 30),
                    'capacity' => $event['capacity'],
                    'price' => $event['price'],
                    'is_published' => $event['is_published'],
                ],
            );
        }
    }
}
