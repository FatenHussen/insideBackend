<?php

namespace Modules\Identity\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Modules\Identity\Database\Factories\UserFactory;

/**
 * @property string $id
 * @property string $phone
 * @property string|null $display_name
 * @property string|null $email
 * @property string|null $profile_image_path
 * @property string|null $home_region_id
 * @property string $preferred_language
 * @property string $status
 * @property CarbonImmutable|null $suspended_at
 * @property string|null $suspension_user_message
 * @property CarbonImmutable|null $phone_released_at
 * @property array<int, string> $requested_account_types
 * @property bool $marketing_opt_in
 * @property CarbonImmutable|null $phone_verified_at
 * @property CarbonImmutable|null $created_at
 */
class User extends Authenticatable
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasUuids;

    protected $table = 'identity_users';

    protected $fillable = ['display_name', 'email', 'preferred_language', 'marketing_opt_in', 'requested_account_types', 'home_region_id'];

    protected $hidden = ['phone', 'profile_image_path'];

    protected function casts(): array
    {
        return [
            'requested_account_types' => 'array',
            'marketing_opt_in' => 'boolean',
            'phone_verified_at' => 'immutable_datetime',
            'suspended_at' => 'immutable_datetime',
            'phone_released_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
