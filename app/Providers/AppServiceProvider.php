<?php

namespace App\Providers;

use App\Policies\PersonalAccessTokenPolicy;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Foundation\DevCommands;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;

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
        $gate->policy(PersonalAccessToken::class, PersonalAccessTokenPolicy::class);

        // `composer run dev` also runs the scheduler, which releases expired seat holds.
        DevCommands::artisan('schedule:work', 'scheduler');
    }
}
