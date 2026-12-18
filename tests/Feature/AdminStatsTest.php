<?php

use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Admin]));
});

test('admins see tickets sold and revenue from confirmed bookings only', function () {
    Booking::factory()->confirmed()->create(['quantity' => 2, 'total_amount' => 50]);
    Booking::factory()->confirmed()->create(['quantity' => 3, 'total_amount' => 30.5]);
    Booking::factory()->create(['quantity' => 4, 'total_amount' => 100]);
    Booking::factory()->confirmed()->create(['status' => BookingStatus::Cancelled, 'quantity' => 1, 'total_amount' => 10]);

    $this->getJson('/api/admin/stats')
        ->assertOk()
        ->assertJsonPath('data.tickets_sold', 5)
        ->assertJsonPath('data.revenue', '80.50')
        ->assertJsonPath('data.confirmed_bookings', 2);
});

test('stats are zero without sales', function () {
    $this->getJson('/api/admin/stats')
        ->assertOk()
        ->assertJsonPath('data.tickets_sold', 0)
        ->assertJsonPath('data.revenue', '0.00');
});

test('non-admins cannot see stats', function (UserRole $role) {
    Sanctum::actingAs(User::factory()->create(['role' => $role]));

    $this->getJson('/api/admin/stats')->assertForbidden();
})->with([UserRole::Organizer, UserRole::Attendee]);

test('stats are served from the cache until a booking changes', function () {
    $booking = Booking::factory()->confirmed()->create(['quantity' => 2]);
    $this->getJson('/api/admin/stats')->assertJsonPath('data.tickets_sold', 2);

    // A write that bypasses the model does not clear the cache, proving the response is cached.
    DB::table('bookings')->where('id', $booking->id)->update(['quantity' => 9]);
    $this->getJson('/api/admin/stats')->assertJsonPath('data.tickets_sold', 2);
    expect(Cache::has(Booking::SALES_STATS_CACHE_KEY))->toBeTrue();

    $booking->refresh()->update(['quantity' => 4]);
    $this->getJson('/api/admin/stats')->assertJsonPath('data.tickets_sold', 4);
});

test('status changes made through conditional updates clear the stats', function () {
    Queue::fake();
    $event = Event::factory()->published()->create(['capacity' => 10, 'date' => now()->addWeek()]);
    $event->reserveSeats(3);
    $booking = Booking::factory()->confirmed()->for($event)->create(['quantity' => 3]);
    $this->getJson('/api/admin/stats')->assertJsonPath('data.tickets_sold', 3);

    expect($booking->cancelConfirmed())->toBeTrue();

    $this->getJson('/api/admin/stats')->assertJsonPath('data.tickets_sold', 0);
});
