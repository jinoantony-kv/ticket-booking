<?php

namespace Database\Factories;

use App\Enums\WaitlistStatus;
use App\Models\Event;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WaitlistEntry>
 */
class WaitlistEntryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'event_id' => Event::factory()->published(),
            'status' => WaitlistStatus::Waiting,
            'notified_at' => null,
        ];
    }

    /**
     * Indicate that the user was already told a seat freed up.
     */
    public function notified(): static
    {
        return $this->state(fn () => [
            'status' => WaitlistStatus::Notified,
            'notified_at' => now(),
        ]);
    }
}
