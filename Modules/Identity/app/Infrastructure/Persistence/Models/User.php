<?php

namespace Modules\Identity\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Modules\Identity\Database\Factories\UserFactory;

/**
 * @property string $id
 * @property string $phone
 * @property string $display_name
 * @property string|null $email
 * @property string|null $profile_image_path
 * @property string $preferred_language
 * @property string $status
 * @property array<int, string> $requested_account_types
 * @property bool $marketing_opt_in
 * @property \Carbon\CarbonImmutable|null $phone_verified_at
 */
class User extends Authenticatable
{
    use HasApiTokens;
    /** @use HasFactory<UserFactory> */
    use HasFactory;
    use HasUuids;

    protected $table = 'identity_users';

    protected $fillable = ['display_name', 'email', 'preferred_language', 'marketing_opt_in', 'requested_account_types'];

    protected $hidden = ['phone', 'profile_image_path'];

    protected function casts(): array
    {
        return ['requested_account_types' => 'array', 'marketing_opt_in' => 'boolean', 'phone_verified_at' => 'immutable_datetime'];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
