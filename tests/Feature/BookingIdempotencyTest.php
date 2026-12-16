<?php

use App\Models\Booking;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('the Idempotency-Key header is required', function () {
    $event = Event::factory()->published()->create();
    Sanctum::actingAs(User::factory()->create());

    $this->postJson("/api/events/{$event->id}/bookings", ['quantity' => 1])->assertBadRequest();

    expect(Booking::count())->toBe(0);
});

test('repeating a request with the same key creates only one booking', function () {
    $event = Event::factory()->published()->create(['capacity' => 10]);
    Sanctum::actingAs(User::factory()->create());

    $first = $this->withHeader('Idempotency-Key', 'key-1')
        ->postJson("/api/events/{$event->id}/bookings", ['quantity' => 2])
        ->assertCreated();

    $this->withHeader('Idempotency-Key', 'key-1')
        ->postJson("/api/events/{$event->id}/bookings", ['quantity' => 2])
        ->assertOk()
        ->assertJsonPath('data.id', $first->json('data.id'));

    expect(Booking::count())->toBe(1)
        ->and($event->refresh()->available_seats)->toBe(8);
});

test('reusing a key for a different request is rejected', function () {
    $event = Event::factory()->published()->create(['capacity' => 10]);
    Sanctum::actingAs(User::factory()->create());

    $this->withHeader('Idempotency-Key', 'key-1')
        ->postJson("/api/events/{$event->id}/bookings", ['quantity' => 2])
        ->assertCreated();

    $this->withHeader('Idempotency-Key', 'key-1')
        ->postJson("/api/events/{$event->id}/bookings", ['quantity' => 3])
        ->assertUnprocessable();

    expect(Booking::count())->toBe(1);
});

test('keys are scoped per user', function () {
    $event = Event::factory()->published()->create(['capacity' => 10]);

    foreach (User::factory()->count(2)->create() as $user) {
        Sanctum::actingAs($user);

        $this->withHeader('Idempotency-Key', 'same-key')
            ->postJson("/api/events/{$event->id}/bookings", ['quantity' => 1])
            ->assertCreated();
    }

    expect(Booking::count())->toBe(2);
});
