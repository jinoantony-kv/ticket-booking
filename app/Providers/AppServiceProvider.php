<?php

namespace App\Providers;

use App\Policies\PersonalAccessTokenPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Requests per minute per IP address on the public event listing.
     */
    public const int PUBLIC_EVENTS_PER_MINUTE = 60;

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

        // Lazy loading a relation inside a loop (an N+1) throws outside production instead of going unnoticed.
        Model::preventLazyLoading(! $this->app->isProduction());

        RateLimiter::for('public-events', fn (Request $request) => Limit::perMinute(self::PUBLIC_EVENTS_PER_MINUTE)->by($request->ip()));

        // `composer run dev` also runs the scheduler, which releases expired seat holds.
        DevCommands::artisan('schedule:work', 'scheduler');
    }
}
