<?php

use App\Models\Event;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('guests see upcoming published events, soonest first, with their organizer', function () {
    $organizer = User::factory()->create(['name' => 'Olive Organizer']);
    $later = Event::factory()->published()->for($organizer, 'organizer')->create(['date' => now()->addDays(10)]);
    $sooner = Event::factory()->published()->for($organizer, 'organizer')->create(['date' => now()->addDays(2)]);
    Event::factory()->create(['date' => now()->addDays(5)]);
    Event::factory()->published()->create(['date' => now()->subDay()]);

    $this->getJson('/api/public/events')
        ->assertOk()
        ->assertJsonPath('data.*.id', [$sooner->id, $later->id])
        ->assertJsonPath('data.0.organizer', ['id' => $organizer->id, 'name' => 'Olive Organizer'])
        ->assertJsonPath('meta.total', 2);
});

test('results are paginated', function () {
    Event::factory()->published()->count(5)->create();

    $this->getJson('/api/public/events?per_page=2&page=3')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.current_page', 3)
        ->assertJsonPath('meta.last_page', 3);

    $this->getJson('/api/public/events?per_page=51')->assertUnprocessable()->assertJsonValidationErrors('per_page');
});

test('events can be filtered', function (array $query, string $expectedTitle) {
    Event::factory()->published()->create([
        'title' => 'Indie Rock Night', 'venue' => 'Blue Room, Kochi', 'price' => 25, 'date' => now()->addDays(3),
    ]);
    Event::factory()->published()->create([
        'title' => 'Tech Talks', 'venue' => 'Hub 9, Bengaluru', 'price' => 0, 'date' => now()->addDays(20), 'capacity' => 5,
    ])->reserveSeats(5);

    $this->getJson('/api/public/events?'.http_build_query($query))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', $expectedTitle);
})->with([
    'search' => [['search' => 'rock'], 'Indie Rock Night'],
    'venue' => [['venue' => 'bengaluru'], 'Tech Talks'],
    'from' => [fn () => ['from' => now()->addDays(10)->toDateString()], 'Tech Talks'],
    'to' => [fn () => ['to' => now()->addDays(3)->toDateString()], 'Indie Rock Night'],
    'price range' => [['min_price' => 10, 'max_price' => 30], 'Indie Rock Night'],
    'free only' => [['max_price' => 0], 'Tech Talks'],
    'with seats' => [['has_seats' => 1], 'Indie Rock Night'],
]);

test('the number of queries does not grow with the number of events', function () {
    $countQueries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/public/events?per_page=50')->assertOk();

        return count(DB::getQueryLog());
    };

    Event::factory()->published()->count(2)->create();
    $queriesForTwo = $countQueries();

    Event::factory()->published()->count(20)->create();
    $queriesForTwentyTwo = $countQueries();

    expect($queriesForTwentyTwo)->toBe($queriesForTwo);
});

test('pages are cached until an event is saved', function () {
    $event = Event::factory()->published()->create(['title' => 'Old title']);
    $this->getJson('/api/public/events')->assertJsonPath('data.0.title', 'Old title');

    // A write that bypasses the model does not touch the cache, proving the page is cached.
    DB::table('events')->where('id', $event->id)->update(['title' => 'Sneaky title']);
    $this->getJson('/api/public/events')->assertJsonPath('data.0.title', 'Old title');

    $event->refresh()->update(['title' => 'New title']);
    $this->getJson('/api/public/events')->assertJsonPath('data.0.title', 'New title');
});

test('the listing is rate limited per ip address', function () {
    foreach (range(1, AppServiceProvider::PUBLIC_EVENTS_PER_MINUTE) as $attempt) {
        $this->getJson('/api/public/events')->assertOk();
    }

    $this->getJson('/api/public/events')->assertTooManyRequests();
});
