<?php

namespace Modules\AccessControl\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Middleware\StaffSessionAuthenticated;

class RouteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->routes(function (): void {
            Route::middleware(['web', 'auth:staff', StaffSessionAuthenticated::class])
                ->prefix('api/v1/admin')
                ->name('api.v1.admin.')
                ->group(module_path('AccessControl', 'routes/admin.php'));
        });
    }
}
