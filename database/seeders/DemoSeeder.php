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
