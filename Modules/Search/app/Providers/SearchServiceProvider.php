<?php

namespace Modules\Search\Providers;

use Illuminate\Support\ServiceProvider;

class SearchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        /** The web pages behind shared /p/… and /offices/… links. */
        $this->loadViewsFrom(module_path('Search', 'resources/views'), 'search');
    }
}
