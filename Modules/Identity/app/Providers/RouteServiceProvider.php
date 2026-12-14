<?php

namespace Modules\Identity\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->routes(function (): void {
            Route::middleware('api')
                ->prefix('api/v1')
                ->name('api.v1.')
                ->group(module_path('Identity', 'routes/api.php'));
            // Staff routes are stateless: bearer tokens only, no session or CSRF.
            Route::middleware('api')
                ->prefix('api/v1')->name('api.v1.')
                ->group(module_path('Identity', 'routes/staff.php'));
        });
    }
}
