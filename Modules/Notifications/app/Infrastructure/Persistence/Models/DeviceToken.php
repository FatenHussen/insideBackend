<?php

namespace Modules\Notifications\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A push registration for one installed app. The raw token is encrypted at
 * rest; uniqueness is enforced on its hash so the same device re-registering
 * moves the token to the current account instead of duplicating it.
 *
 * @property string $id
 * @property string $user_id
 * @property string $platform
 * @property string $token_hash
 * @property string $token
 * @property CarbonImmutable $last_registered_at
 * @property CarbonImmutable|null $revoked_at
 */
final class DeviceToken extends Model
{
    use HasUuids;

    /** @var list<string> */
    public const PLATFORMS = ['android', 'ios', 'web'];

    protected $table = 'notification_device_tokens';

    protected $guarded = ['id'];

    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'last_registered_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
