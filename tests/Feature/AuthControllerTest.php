<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;

uses(RefreshDatabase::class);

test('logout revokes only the token used for the request', function () {
    $user = User::factory()->create();
    $currentToken = $user->createToken('current');
    $otherToken = $user->createToken('other');

    $this->withToken($currentToken->plainTextToken)
        ->postJson('/api/logout')
        ->assertNoContent();

    expect(PersonalAccessToken::find($currentToken->accessToken->id))->toBeNull()
        ->and(PersonalAccessToken::find($otherToken->accessToken->id))->not->toBeNull();
});

test('user can revoke their own token', function () {
    $user = User::factory()->create();
    $authToken = $user->createToken('auth');
    $tokenToRevoke = $user->createToken('laptop')->accessToken;

    $this->withToken($authToken->plainTextToken)
        ->deleteJson("/api/tokens/{$tokenToRevoke->id}")
        ->assertNoContent();

    expect(PersonalAccessToken::find($tokenToRevoke->id))->toBeNull();
});

test('non-admin cannot revoke another users token', function (UserRole $role) {
    $user = User::factory()->create(['role' => $role]);
    $otherUsersToken = User::factory()->create()->createToken('theirs')->accessToken;

    $this->withToken($user->createToken('auth')->plainTextToken)
        ->deleteJson("/api/tokens/{$otherUsersToken->id}")
        ->assertForbidden();

    expect(PersonalAccessToken::find($otherUsersToken->id))->not->toBeNull();
})->with([UserRole::Organizer, UserRole::Attendee]);

test('admin can revoke any users token', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $otherUsersToken = User::factory()->create()->createToken('theirs')->accessToken;

    $this->withToken($admin->createToken('auth')->plainTextToken)
        ->deleteJson("/api/tokens/{$otherUsersToken->id}")
        ->assertNoContent();

    expect(PersonalAccessToken::find($otherUsersToken->id))->toBeNull();
});
