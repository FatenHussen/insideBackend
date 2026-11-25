<?php

namespace Modules\Settings\Application\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\Identity\Domain\Contracts\AuthenticationSettings;
use Modules\Settings\Domain\Rules\AuthenticationSettingSchema;
use Modules\Settings\Infrastructure\Persistence\Models\AuthenticationConfiguration;

final class AuthenticationSettingsService implements AuthenticationSettings
{
    public const CACHE_KEY = 'inside.authentication-settings.v1';

    /** @return array<string, int|array<int, string>> */
    public function all(): array
    {
        if (! Schema::hasTable('authentication_settings')) {
            return AuthenticationSettingSchema::DEFAULTS;
        }

        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            $configuration = AuthenticationConfiguration::query()->find(AuthenticationConfiguration::SINGLETON_ID);

            if ($configuration === null) {
                return AuthenticationSettingSchema::DEFAULTS;
            }

            $settings = [];

            foreach (AuthenticationSettingSchema::DEFAULTS as $key => $default) {
                $value = $configuration->getAttribute($key);
                $settings[$key] = is_array($default) ? array_values((array) $value) : (int) $value;
            }

            return $settings;
        });
    }

    public function invalidate(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
