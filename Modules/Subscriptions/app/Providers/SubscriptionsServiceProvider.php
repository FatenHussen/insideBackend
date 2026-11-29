<?php

namespace Modules\Subscriptions\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;
use Modules\Subscriptions\Domain\Contracts\LaunchSchedule;
use Modules\Subscriptions\Infrastructure\Entitlements\SubscriptionEntitlements;
use Modules\Subscriptions\Infrastructure\Settings\ConfiguredLaunchSchedule;

class SubscriptionsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(LaunchSchedule::class, ConfiguredLaunchSchedule::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Subscriptions', 'database/migrations'));
        /**
         * Bound in boot so this module is the entitlement source regardless of
         * the order the two providers were registered in.
         */
        $this->app->bind(OrganizationEntitlements::class, SubscriptionEntitlements::class);
    }
}
