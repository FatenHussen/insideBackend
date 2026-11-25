<?php

namespace App\Providers;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use Modules\Audit\Application\Services\DatabaseAuditRecorder;
use Modules\Identity\Domain\Contracts\AuthenticationSettings;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Integrations\UnavailableSmsProvider;
use Modules\Identity\Infrastructure\Persistence\Models\PersonalAccessToken;
use Modules\Settings\Application\Services\AuthenticationSettingsService;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AuditRecorder::class, DatabaseAuditRecorder::class);
        $this->app->singleton(AuthenticationSettings::class, AuthenticationSettingsService::class);
        $this->app->bind(SmsProviderInterface::class, UnavailableSmsProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
    }
}
