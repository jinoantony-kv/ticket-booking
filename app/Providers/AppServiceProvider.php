<?php

namespace App\Providers;

use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(Gate $gate): void
    {
        $gate->define('create-events', function (User $user) {
            return $user->role === UserRole::Admin || $user->role === UserRole::Organizer;
        });

        $gate->define('manage-events', function (User $user, Event $event) {
            return (
                $user->role === UserRole::Admin ||
                ($user->role === UserRole::Organizer &&
                    $event->created_by === $user->id)
            );
        });
    }
}
