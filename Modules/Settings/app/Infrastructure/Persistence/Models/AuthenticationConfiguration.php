<?php

namespace Modules\Settings\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Settings\Database\Factories\AuthenticationConfigurationFactory;
use Modules\Settings\Domain\Rules\AuthenticationSettingSchema;

#[UseFactory(AuthenticationConfigurationFactory::class)]
class AuthenticationConfiguration extends Model
{
    /** @use HasFactory<AuthenticationConfigurationFactory> */
    use HasFactory;

    use HasUuids;

    public const SINGLETON_ID = '00000000-0000-4000-8000-000000000001';

    protected $table = 'authentication_settings';

    protected $guarded = ['id', 'updated_by', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        $casts = ['supported_languages' => 'array'];

        foreach (array_keys(AuthenticationSettingSchema::BOUNDS) as $key) {
            $casts[$key] = 'integer';
        }

        $casts['otp_length'] = 'integer';

        return $casts;
    }
}
