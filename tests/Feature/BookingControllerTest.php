<?php

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Event;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

/**
 * Create a pending hold that has actually taken its seats from the event.
 */
function heldBooking(Event $event, User $user, int $quantity = 2, array $attributes = []): Booking
{
    $event->reserveSeats($quantity);

    return Booking::factory()->for($event)->for($user)->create([
        'quantity' => $quantity,
        ...$attributes,
    ]);
}

test('user holds seats for ten minutes', function () {
    $this->freezeSecond();
    $event = Event::factory()->published()->create(['capacity' => 50, 'price' => 12.50]);
    Sanctum::actingAs($user = User::factory()->create());

    $this->postJson("/api/events/{$event->id}/bookings", ['quantity' => 3])
        ->assertCreated()
        ->assertJsonPath('data.status', BookingStatus::Pending->value)
        ->assertJsonPath('data.quantity', 3)
        ->assertJsonPath('data.total_amount', '37.50')
        ->assertJsonPath('data.expires_at', now()->addMinutes(10)->toJSON());

    expect($event->refresh()->available_seats)->toBe(47)
        ->and($user->bookings()->sole()->status)->toBe(BookingStatus::Pending);
});

test('holding more seats than are available is rejected and nothing is kept', function () {
    $event = Event::factory()->published()->create(['capacity' => 2]);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/events/{$event->id}/bookings", ['quantity' => 3])->assertConflict();

    expect($event->refresh()->available_seats)->toBe(2)
        ->and(Booking::count())->toBe(0);
});

test('quantity must be between 1 and 10', function (int $quantity) {
    $event = Event::factory()->published()->create(['capacity' => 50]);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/events/{$event->id}/bookings", ['quantity' => $quantity])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('quantity');
})->with([0, 11]);

test('unpublished and past events cannot be booked', function (array $state) {
    $event = Event::factory()->create($state);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/events/{$event->id}/bookings", ['quantity' => 1])->assertUnprocessable();

    expect(Booking::count())->toBe(0);
})->with([
    'unpublished' => [['is_published' => false]],
    'past' => [['is_published' => true, 'date' => now()->subDay()]],
]);

test('user cannot hold seats for a second event while a hold is active', function () {
    $user = User::factory()->create();
    heldBooking(Event::factory()->published()->create(), $user);
    $otherEvent = Event::factory()->published()->create(['capacity' => 10]);
    Sanctum::actingAs($user);

    $this->postJson("/api/events/{$otherEvent->id}/bookings", ['quantity' => 1])->assertConflict();

    expect($otherEvent->refresh()->available_seats)->toBe(10);
});

test('a run-out hold the sweeper has not reached does not block a new hold', function () {
    $user = User::factory()->create();
    $oldEvent = Event::factory()->published()->create(['capacity' => 10]);
    $staleHold = heldBooking($oldEvent, $user, 4, ['expires_at' => now()->subMinute()]);
    $newEvent = Event::factory()->published()->create();
    Sanctum::actingAs($user);

    $this->postJson("/api/events/{$newEvent->id}/bookings", ['quantity' => 1])->assertCreated();

    expect($staleHold->refresh()->status)->toBe(BookingStatus::Expired)
        ->and($oldEvent->refresh()->available_seats)->toBe(10);
});

test('owner can cancel a hold and the seats are returned', function () {
    $user = User::factory()->create();
    $event = Event::factory()->published()->create(['capacity' => 10]);
    $booking = heldBooking($event, $user, 3);
    Sanctum::actingAs($user);

    $this->deleteJson("/api/bookings/{$booking->id}")->assertNoContent();

    expect($booking->refresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($event->refresh()->available_seats)->toBe(10);
});

test('confirmed bookings cannot be cancelled yet', function () {
    $user = User::factory()->create();
    $booking = Booking::factory()->confirmed()->for($user)->create();
    Sanctum::actingAs($user);

    $this->deleteJson("/api/bookings/{$booking->id}")->assertConflict();

    expect($booking->refresh()->status)->toBe(BookingStatus::Confirmed);
});

test('other users cannot view, pay for or cancel a booking', function () {
    $booking = Booking::factory()->create();
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Organizer]));

    $this->getJson("/api/bookings/{$booking->id}")->assertForbidden();
    $this->postJson("/api/bookings/{$booking->id}/pay")->assertForbidden();
    $this->deleteJson("/api/bookings/{$booking->id}")->assertForbidden();
});

test('admin can view any booking', function () {
    $booking = Booking::factory()->create();
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));

    $this->getJson("/api/bookings/{$booking->id}")->assertOk()->assertJsonPath('data.id', $booking->id);
});

test('paying for an active hold starts one pending payment for the total', function () {
    $user = User::factory()->create();
    $booking = Booking::factory()->for($user)->create(['quantity' => 2, 'unit_price' => 10, 'total_amount' => 20]);
    Sanctum::actingAs($user);

    $reference = $this->postJson("/api/bookings/{$booking->id}/pay")
        ->assertCreated()
        ->assertJsonPath('data.amount', '20.00')
        ->assertJsonPath('data.status', PaymentStatus::Pending->value)
        ->json('data.reference');

    $this->postJson("/api/bookings/{$booking->id}/pay")
        ->assertOk()
        ->assertJsonPath('data.reference', $reference);

    expect(Payment::count())->toBe(1);
});

test('a hold that ran out cannot be paid for', function () {
    $user = User::factory()->create();
    $booking = Booking::factory()->pastExpiry()->for($user)->create();
    Sanctum::actingAs($user);

    $this->postJson("/api/bookings/{$booking->id}/pay")->assertConflict();

    expect(Payment::count())->toBe(0);
});

test('lowering capacity keeps held seats and cannot drop below them', function () {
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $event = Event::factory()->published()->create(['capacity' => 10, 'created_by' => $organizer->id]);
    heldBooking($event, User::factory()->create(), 6);
    Sanctum::actingAs($organizer);

    $this->putJson("/api/events/{$event->id}", ['capacity' => 5])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('capacity');
    expect($event->refresh())->capacity->toBe(10)->available_seats->toBe(4);

    $this->putJson("/api/events/{$event->id}", ['capacity' => 8])
        ->assertOk()
        ->assertJsonPath('data.available_seats', 2);
    expect($event->refresh())->capacity->toBe(8)->available_seats->toBe(2);
});
