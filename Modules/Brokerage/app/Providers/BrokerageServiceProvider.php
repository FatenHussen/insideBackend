<?php

namespace Modules\Brokerage\Providers;

use Illuminate\Support\ServiceProvider;

class BrokerageServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Brokerage', 'database/migrations'));
    }
}
