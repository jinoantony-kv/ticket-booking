<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

class PersonalAccessTokenPolicy
{
    /**
     * Determine whether the user can revoke the token: admins may revoke any token, everyone else only their own.
     */
    public function delete(User $user, PersonalAccessToken $token): bool
    {
        return $user->role === UserRole::Admin || $token->tokenable()->is($user);
    }
}
