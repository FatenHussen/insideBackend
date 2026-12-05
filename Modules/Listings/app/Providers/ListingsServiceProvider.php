<?php

namespace Modules\Listings\Providers;

use Illuminate\Support\ServiceProvider;

class ListingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Listings', 'database/migrations'));
    }
}
