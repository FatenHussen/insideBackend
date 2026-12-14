<?php

namespace Modules\Identity\Providers;

use Illuminate\Console\Scheduling\Schedule;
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

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('identity:process-deletions')->everyFiveMinutes()->withoutOverlapping();
        });
    }
}
