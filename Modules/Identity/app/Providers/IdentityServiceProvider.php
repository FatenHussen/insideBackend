<?php

namespace Modules\Identity\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\Identity\Console\ProcessAccountDeletions;
use Modules\Identity\Console\ReleaseDeletedCustomerPhones;
use Modules\Identity\Infrastructure\Integrations\PurgeProfileOnDeletion;
use Modules\Identity\Infrastructure\Integrations\RegionDirectory;

class IdentityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        /** Region names looked up for profiles are reused until the request ends. */
        $this->app->scoped(RegionDirectory::class);
        $this->app->tag([PurgeProfileOnDeletion::class], 'inside.customer_deletion_participants');
    }

    public function boot(): void
    {
        $this->commands([ProcessAccountDeletions::class, ReleaseDeletedCustomerPhones::class]);
        /** Email templates such as the staff invitation, referenced as identity::mail.*. */
        $this->loadViewsFrom(module_path('Identity', 'resources/views'), 'identity');

        // Shared by the staff login, MFA and invitation acceptance endpoints, per client IP.
        RateLimiter::for('staff-auth', fn (Request $request): Limit => Limit::perMinute(30)->by('staff-auth:'.$request->ip()));
        // Customer register/login, per client IP, with its own counter: a plain
        // numeric throttle would share one guest key with every public route.
        RateLimiter::for('customer-auth', fn (Request $request): Limit => Limit::perMinute(20)->by('customer-auth:'.$request->ip()));

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('identity:process-deletions')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('identity:release-deleted-phones')->hourly()->withoutOverlapping();
            // Expired staff challenge/access tokens and customer tokens are removed a day after expiry.
            $schedule->command('sanctum:prune-expired --hours=24')->daily();
        });
    }
}
