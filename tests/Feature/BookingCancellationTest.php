<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Jobs\NotifyNextWaitlistedUser;
use App\Models\Booking;
use App\Models\Event;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * A paid booking whose seats were really taken from a 10-seat event happening at the given time.
 */
function paidBooking(DateTimeInterface $eventDate, int $quantity = 2): Booking
{
    $event = Event::factory()->published()->create(['capacity' => 10, 'date' => $eventDate]);
    $event->reserveSeats($quantity);
    $booking = Booking::factory()->confirmed()->for($event)->create(['quantity' => $quantity]);
    Payment::factory()->for($booking)->create(['status' => PaymentStatus::Succeeded]);

    return $booking;
}

test('a confirmed booking can be cancelled more than 24 hours ahead: seats return and payment is refunded', function () {
    Queue::fake();
    $booking = paidBooking(now()->addHours(25), quantity: 3);
    Sanctum::actingAs($booking->user);

    $this->deleteJson("/api/bookings/{$booking->id}")->assertNoContent();

    expect($booking->refresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->event->available_seats)->toBe(10)
        ->and($booking->payments()->sole()->status)->toBe(PaymentStatus::Refunded);
    Queue::assertPushed(NotifyNextWaitlistedUser::class, fn ($job) => $job->event->is($booking->event));
});

test('a confirmed booking cannot be cancelled within 24 hours of the event', function () {
    $booking = paidBooking(now()->addHours(23));
    Sanctum::actingAs($booking->user);

    $this->deleteJson("/api/bookings/{$booking->id}")
        ->assertConflict()
        ->assertJsonPath('message', 'Bookings can only be cancelled up to 24 hours before the event.');

    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->event->available_seats)->toBe(8)
        ->and($booking->payments()->sole()->status)->toBe(PaymentStatus::Succeeded);
});

test('cancelling twice only returns the seats once', function () {
    $booking = paidBooking(now()->addDays(3));
    Sanctum::actingAs($booking->user);

    $this->deleteJson("/api/bookings/{$booking->id}")->assertNoContent();
    $this->deleteJson("/api/bookings/{$booking->id}")->assertConflict();

    expect($booking->event->refresh()->available_seats)->toBe(10);
});

test('expired bookings cannot be cancelled', function () {
    $booking = Booking::factory()->expired()->create();
    Sanctum::actingAs($booking->user);

    $this->deleteJson("/api/bookings/{$booking->id}")->assertConflict();
});
