<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * Define the model's default state: an active hold. Note the factory does not take seats from the
     * event; use Event::reserveSeats() in tests that care about seat counts.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 4);
        $unitPrice = fake()->randomFloat(2, 5, 100);

        return [
            'user_id' => User::factory(),
            'event_id' => Event::factory()->published(),
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'total_amount' => round($unitPrice * $quantity, 2),
            'status' => BookingStatus::Pending,
            'expires_at' => now()->addMinutes(Booking::HOLD_MINUTES),
            'confirmed_at' => null,
        ];
    }

    /**
     * Indicate that the hold ran out but has not been released yet.
     */
    public function pastExpiry(): static
    {
        return $this->state(fn () => [
            'expires_at' => now()->subMinute(),
        ]);
    }

    /**
     * Indicate that the hold was released by the expiry sweeper.
     */
    public function expired(): static
    {
        return $this->pastExpiry()->state(fn () => [
            'status' => BookingStatus::Expired,
        ]);
    }

    /**
     * Indicate that the booking was paid for.
     */
    public function confirmed(): static
    {
        return $this->state(fn () => [
            'status' => BookingStatus::Confirmed,
            'confirmed_at' => now(),
        ]);
    }
}
