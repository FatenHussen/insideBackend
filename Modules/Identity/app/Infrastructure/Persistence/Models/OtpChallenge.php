<?php

namespace Modules\Identity\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $phone_hash
 * @property string $phone
 * @property string $code_hash
 * @property string $device_hash
 * @property string $purpose
 * @property string|null $user_id
 * @property string $delivery_status
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $consumed_at
 * @property CarbonImmutable|null $invalidated_at
 */
class OtpChallenge extends Model
{
    use HasUuids;

    protected $guarded = ['*'];

    protected $hidden = ['phone', 'code_hash', 'phone_hash', 'device_hash'];

    protected function casts(): array
    {
        return ['phone' => 'encrypted', 'expires_at' => 'immutable_datetime', 'consumed_at' => 'immutable_datetime', 'invalidated_at' => 'immutable_datetime'];
    }
}
