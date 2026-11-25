<?php

namespace Modules\Settings\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Settings\Application\Services\AuthenticationSettingsService;
use Modules\Settings\Domain\Rules\AuthenticationSettingSchema;
use Modules\Settings\Infrastructure\Persistence\Models\AuthenticationConfiguration;

class AuthenticationConfigurationSeeder extends Seeder
{
    public function run(): void
    {
        if (! AuthenticationConfiguration::query()->whereKey(AuthenticationConfiguration::SINGLETON_ID)->exists()) {
            (new AuthenticationConfiguration)->forceFill([
                'id' => AuthenticationConfiguration::SINGLETON_ID,
                ...AuthenticationSettingSchema::DEFAULTS,
            ])->save();
        }

        app(AuthenticationSettingsService::class)->invalidate();
    }
}
