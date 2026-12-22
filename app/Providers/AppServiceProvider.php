<?php

namespace App\Providers;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\TrustedProxies;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;
use Modules\Audit\Application\Services\DatabaseAuditRecorder;
use Modules\Identity\Domain\Contracts\AuthenticationSettings;
use Modules\Identity\Domain\Contracts\SmsProviderInterface;
use Modules\Identity\Infrastructure\Integrations\HttpGatewaySmsProvider;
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
        // OTP SMS: the operator gateway only when explicitly configured; otherwise sending is refused.
        $this->app->bind(SmsProviderInterface::class, fn ($app): SmsProviderInterface => config('identity.sms.driver') === 'http'
            ? $app->make(HttpGatewaySmsProvider::class)
            : new UnavailableSmsProvider);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        TrustedProxies::apply(config('app.trusted_proxies'));
    }
}
