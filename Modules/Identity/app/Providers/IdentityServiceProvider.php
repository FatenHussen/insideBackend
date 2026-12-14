<?php

namespace Modules\Identity\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Console\ProcessAccountDeletions;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        $this->commands([ProcessAccountDeletions::class]);

        // Shared by the staff login and MFA endpoints, per client IP.
        RateLimiter::for('staff-auth', fn (Request $request): Limit => Limit::perMinute(30)->by('staff-auth:'.$request->ip()));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('identity:process-deletions')->everyFiveMinutes()->withoutOverlapping();
            // Expired staff challenge/access tokens and customer tokens are removed a day after expiry.
            $schedule->command('sanctum:prune-expired --hours=24')->daily();
        });
    }
}
