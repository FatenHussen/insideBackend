<?php

namespace Modules\Settings\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Settings\Domain\Rules\AuthenticationSettingSchema;
use Modules\Settings\Infrastructure\Persistence\Models\AuthenticationConfiguration;

/** @extends Factory<AuthenticationConfiguration> */
class AuthenticationConfigurationFactory extends Factory
{
    protected $model = AuthenticationConfiguration::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'id' => AuthenticationConfiguration::SINGLETON_ID,
            ...AuthenticationSettingSchema::DEFAULTS,
        ];
    }
}
