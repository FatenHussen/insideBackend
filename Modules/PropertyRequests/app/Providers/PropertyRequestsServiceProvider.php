<?php

namespace Modules\PropertyRequests\Providers;

use Illuminate\Support\ServiceProvider;

class PropertyRequestsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('PropertyRequests', 'database/migrations'));
    }
}
