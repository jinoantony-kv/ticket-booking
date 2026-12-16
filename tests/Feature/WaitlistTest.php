<?php

use App\Enums\BookingStatus;
use App\Enums\WaitlistStatus;
use App\Jobs\NotifyNextWaitlistedUser;
use App\Mail\WaitlistSeatAvailableMail;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use App\Models\WaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

function soldOutEvent(int $capacity = 2): Event
{
    $event = Event::factory()->published()->create(['capacity' => $capacity]);
    $event->reserveSeats($capacity);

    return $event;
}

test('users join a sold-out event waitlist in order', function () {
    $event = soldOutEvent();

    foreach ([1, 2] as $expectedPosition) {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson("/api/events/{$event->id}/waitlist")
            ->assertCreated()
            ->assertJsonPath('data.status', WaitlistStatus::Waiting->value)
            ->assertJsonPath('data.position', $expectedPosition);
    }
});

test('the waitlist is only for sold-out events', function () {
    $event = Event::factory()->published()->create(['capacity' => 5]);
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/events/{$event->id}/waitlist")->assertConflict();

    expect(WaitlistEntry::count())->toBe(0);
});

test('a user can only wait once per event', function () {
    $event = soldOutEvent();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/events/{$event->id}/waitlist")->assertCreated();
    $this->postJson("/api/events/{$event->id}/waitlist")->assertConflict();
});

test('users list and leave their own waitlist entries only', function () {
    $entry = WaitlistEntry::factory()->create();
    $someoneElses = WaitlistEntry::factory()->create();
    Sanctum::actingAs($entry->user);

    $this->getJson('/api/waitlist')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $entry->id);
    $this->deleteJson("/api/waitlist/{$someoneElses->id}")->assertForbidden();
    $this->deleteJson("/api/waitlist/{$entry->id}")->assertNoContent();

    expect(WaitlistEntry::find($entry->id))->toBeNull();
});

test('when a seat frees up only the first waiting user is emailed', function () {
    Mail::fake();
    $event = soldOutEvent();
    $first = WaitlistEntry::factory()->for($event)->create();
    $second = WaitlistEntry::factory()->for($event)->create();
    $hold = Booking::factory()->for($event)->create(['quantity' => 1]);

    $hold->releaseHold(BookingStatus::Cancelled);

    Mail::assertSent(WaitlistSeatAvailableMail::class, 1);
    Mail::assertSent(WaitlistSeatAvailableMail::class, fn ($mail) => $mail->hasTo($first->user->email));
    expect($first->refresh()->status)->toBe(WaitlistStatus::Notified)
        ->and($first->notified_at)->not->toBeNull()
        ->and($second->refresh()->status)->toBe(WaitlistStatus::Waiting);
});

test('nobody is emailed if the seats are gone again by the time the job runs', function () {
    Mail::fake();
    $event = soldOutEvent();
    $entry = WaitlistEntry::factory()->for($event)->create();

    (new NotifyNextWaitlistedUser($event))->handle();

    Mail::assertNothingSent();
    expect($entry->refresh()->status)->toBe(WaitlistStatus::Waiting);
});

test('a notified user can join the waitlist again', function () {
    $event = soldOutEvent();
    $entry = WaitlistEntry::factory()->notified()->for($event)->create();
    Sanctum::actingAs($entry->user);

    $this->postJson("/api/events/{$event->id}/waitlist")->assertCreated();
});
