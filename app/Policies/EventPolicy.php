<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    /**
     * Determine whether the user can create events.
     */
    public function create(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Organizer], true);
    }

    /**
     * Determine whether the user can update the event.
     */
    public function update(User $user, Event $event): bool
    {
        return $this->isAdminOrOwningOrganizer($user, $event);
    }

    /**
     * Determine whether the user can publish the event.
     */
    public function publish(User $user, Event $event): bool
    {
        return $this->isAdminOrOwningOrganizer($user, $event);
    }

    /**
     * Admins may manage any event; organizers only the events they created.
     */
    private function isAdminOrOwningOrganizer(User $user, Event $event): bool
    {
        return $user->role === UserRole::Admin
            || ($user->role === UserRole::Organizer && $event->created_by === $user->id);
    }
}
