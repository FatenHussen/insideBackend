<?php

namespace Modules\Identity\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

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
