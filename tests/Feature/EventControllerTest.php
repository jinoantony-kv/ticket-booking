<?php

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake(Event::POSTER_DISK);
});

function eventPayload(array $overrides = []): array
{
    return [
        'title' => 'Jazz Night',
        'venue' => 'Town Hall',
        'date' => now()->addMonth()->toDateTimeString(),
        'capacity' => 100,
        'price' => 25,
        ...$overrides,
    ];
}

test('organizer stores an event with a private poster and gets a signed poster url', function () {
    Storage::persistentFake(Event::POSTER_DISK, ['serve' => true]);
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    Sanctum::actingAs($organizer);

    $response = $this->postJson('/api/events', eventPayload([
        'poster_image' => UploadedFile::fake()->image('poster.png'),
    ]));

    $response->assertCreated()->assertJsonPath('data.created_by', $organizer->id);

    $event = Event::sole();
    Storage::disk(Event::POSTER_DISK)->assertExists($event->poster_image);
    $posterUrl = $response->json('data.poster_url');
    expect($posterUrl)->toContain('signature=');

    $this->app['auth']->forgetGuards();
    $this->get($posterUrl)->assertOk();
    $this->get(str_replace('signature=', 'signature=tampered', $posterUrl))->assertForbidden();
});

test('attendee cannot store an event', function () {
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Attendee]));

    $this->postJson('/api/events', eventPayload())->assertForbidden();

    expect(Event::count())->toBe(0);
});

test('updating with a new poster replaces and deletes the old one', function () {
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $oldPoster = UploadedFile::fake()->image('old.png')->store('posters', Event::POSTER_DISK);
    $event = Event::factory()->create(['created_by' => $organizer->id, 'poster_image' => $oldPoster]);
    Sanctum::actingAs($organizer);

    $this->putJson("/api/events/{$event->id}", [
        'poster_image' => UploadedFile::fake()->image('new.png'),
    ])->assertOk();

    $event->refresh();
    expect($event->poster_image)->not->toBe($oldPoster);
    Storage::disk(Event::POSTER_DISK)->assertMissing($oldPoster);
    Storage::disk(Event::POSTER_DISK)->assertExists($event->poster_image);
});

test('updating without a poster keeps the existing one', function () {
    $organizer = User::factory()->create(['role' => UserRole::Organizer]);
    $poster = UploadedFile::fake()->image('poster.png')->store('posters', Event::POSTER_DISK);
    $event = Event::factory()->create(['created_by' => $organizer->id, 'poster_image' => $poster]);
    Sanctum::actingAs($organizer);

    $this->putJson("/api/events/{$event->id}", ['title' => 'Renamed'])->assertOk();

    expect($event->refresh())
        ->title->toBe('Renamed')
        ->poster_image->toBe($poster);
    Storage::disk(Event::POSTER_DISK)->assertExists($poster);
});

test('organizer cannot update another organizers event', function () {
    $event = Event::factory()->create();
    Sanctum::actingAs(User::factory()->create(['role' => UserRole::Organizer]));

    $this->putJson("/api/events/{$event->id}", ['title' => 'Hijacked'])->assertForbidden();
});

test('owning organizer and admin can publish an event', function (UserRole $role, bool $ownsEvent) {
    $user = User::factory()->create(['role' => $role]);
    $event = Event::factory()->create($ownsEvent ? ['created_by' => $user->id] : []);
    Sanctum::actingAs($user);

    $this->patchJson("/api/events/{$event->id}/publish")
        ->assertOk()
        ->assertJsonPath('data.is_published', true);

    expect($event->refresh()->is_published)->toBeTrue();
})->with([
    'owning organizer' => [UserRole::Organizer, true],
    'admin' => [UserRole::Admin, false],
]);

test('non-owning organizer and attendee cannot publish an event', function (UserRole $role) {
    $event = Event::factory()->create();
    Sanctum::actingAs(User::factory()->create(['role' => $role]));

    $this->patchJson("/api/events/{$event->id}/publish")->assertForbidden();

    expect($event->refresh()->is_published)->toBeFalse();
})->with([UserRole::Organizer, UserRole::Attendee]);
