<?php

namespace Modules\Content\Providers;

use Illuminate\Support\ServiceProvider;

class ContentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Content', 'database/migrations'));
        /** The public website pages: landing, /terms and /privacy. */
        $this->loadViewsFrom(module_path('Content', 'resources/views'), 'content');
    }
}
