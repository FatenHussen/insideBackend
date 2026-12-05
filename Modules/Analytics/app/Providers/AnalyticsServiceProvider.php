<?php

namespace Modules\Analytics\Providers;

use App\Shared\Contracts\AnalyticsRecorder;
use Illuminate\Support\ServiceProvider;
use Modules\Analytics\Application\Services\DatabaseAnalyticsRecorder;

class AnalyticsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(AnalyticsRecorder::class, DatabaseAnalyticsRecorder::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Analytics', 'database/migrations'));
    }
}
