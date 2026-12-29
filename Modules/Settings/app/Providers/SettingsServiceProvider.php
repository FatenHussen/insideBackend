<?php

namespace Modules\Settings\Providers;

use App\Shared\Contracts\SupportContactSource;
use Illuminate\Support\ServiceProvider;
use Modules\Settings\Infrastructure\Integrations\StoredSupportContact;

class SettingsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(SupportContactSource::class, StoredSupportContact::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path('Settings', 'database/migrations'));
    }
}
