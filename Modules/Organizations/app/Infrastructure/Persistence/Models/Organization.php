<?php

namespace Modules\Organizations\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $owner_user_id
 * @property string $slug
 * @property string $commercial_name
 * @property array<int, string>|null $contact_numbers
 * @property string|null $address
 * @property string|null $commercial_registration_hash
 * @property string|null $region_id
 * @property string|null $whatsapp_number
 * @property string|null $logo_path
 * @property string|null $cover_path
 * @property string $verification_status
 * @property string $account_status
 * @property \Carbon\CarbonImmutable|null $verified_at
 * @property \Carbon\CarbonImmutable|null $suspended_at
 * @property string|null $suspension_reason The public reason shown to the office; the internal one is audited only
 * @property string|null $working_hours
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
            'suspended_at' => 'immutable_datetime',
            'profile_version' => 'integer',
        ];
    }
}
