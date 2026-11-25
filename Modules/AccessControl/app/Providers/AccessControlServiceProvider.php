<?php

namespace Modules\AccessControl\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\AccessControl\Console\CreateAdministrator;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\AccessControl\Policies\RolePolicy;
use Modules\AccessControl\Policies\StaffPolicy;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

class AccessControlServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        Gate::policy(StaffUser::class, StaffPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        $this->commands([CreateAdministrator::class]);
    }
}
