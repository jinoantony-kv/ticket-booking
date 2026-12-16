<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'provider_reference' => Payment::newProviderReference(),
            'amount' => fn (array $attributes) => Booking::find($attributes['booking_id'])->total_amount,
            'status' => PaymentStatus::Pending,
            'payload' => null,
        ];
    }
}
