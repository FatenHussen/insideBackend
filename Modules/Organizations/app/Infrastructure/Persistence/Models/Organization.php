<?php

namespace Modules\Organizations\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $owner_user_id
 * @property string $commercial_name
 * @property string $commercial_registration_hash
 * @property string|null $logo_path
 * @property string $verification_status
 * @property string $account_status
 * @property int $profile_version
 */
final class Organization extends Model
{
    use HasUuids;

    protected $guarded = ['id', 'owner_user_id', 'verification_status', 'account_status', 'verified_at'];

    protected $hidden = ['commercial_registration_number', 'commercial_registration_hash'];

    protected function casts(): array
    {
        return [
            'commercial_registration_number' => 'encrypted',
            'contact_numbers' => 'array',
            'verified_at' => 'immutable_datetime',
            'profile_version' => 'integer',
        ];
    }
}
