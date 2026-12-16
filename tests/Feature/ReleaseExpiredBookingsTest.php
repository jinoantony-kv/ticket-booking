<?php

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Event;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('run-out holds are expired and their seats returned; others are untouched', function () {
    $event = Event::factory()->published()->create(['capacity' => 20]);
    $event->reserveSeats(3 + 4 + 5);
    $runOut = Booking::factory()->pastExpiry()->for($event)->create(['quantity' => 3]);
    $active = Booking::factory()->for($event)->create(['quantity' => 4]);
    $confirmed = Booking::factory()->confirmed()->pastExpiry()->for($event)->create(['quantity' => 5]);

    $this->artisan('bookings:release-expired')
        ->expectsOutput('Released 1 expired booking(s).')
        ->assertSuccessful();

    expect($runOut->refresh()->status)->toBe(BookingStatus::Expired)
        ->and($active->refresh()->status)->toBe(BookingStatus::Pending)
        ->and($confirmed->refresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($event->refresh()->available_seats)->toBe(20 - 4 - 5);
});

test('running twice does not return seats twice', function () {
    $event = Event::factory()->published()->create(['capacity' => 10]);
    $event->reserveSeats(2);
    Booking::factory()->pastExpiry()->for($event)->create(['quantity' => 2]);

    $this->artisan('bookings:release-expired')->assertSuccessful();
    $this->artisan('bookings:release-expired')->expectsOutput('Released 0 expired booking(s).');

    expect($event->refresh()->available_seats)->toBe(10);
});

test('the release runs every minute', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('bookings:release-expired');
});
