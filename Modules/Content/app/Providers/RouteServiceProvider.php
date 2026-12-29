<?php

namespace Modules\Content\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->routes(function (): void {
            Route::middleware('api')
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(module_path('Content', 'routes/api.php'));
            // Stateless public pages: no session, cookies or CSRF.
            Route::middleware(SubstituteBindings::class)->group(module_path('Content', 'routes/web.php'));
        });
    }
}
