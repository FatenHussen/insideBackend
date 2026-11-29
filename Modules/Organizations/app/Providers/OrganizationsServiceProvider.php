<?php

namespace Modules\Organizations\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;
use Modules\Organizations\Infrastructure\Entitlements\NoOrganizationEntitlements;

class OrganizationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        /**
         * Grants nothing unless an entitlement source is bound. Subscriptions
         * replaces this binding when that module is enabled.
         */
        $this->app->bindIf(OrganizationEntitlements::class, NoOrganizationEntitlements::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Organizations', 'database/migrations'));
    }
}
