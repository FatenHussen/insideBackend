<?php

namespace Modules\Organizations\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $organization_id
 * @property int $submission_version
 * @property int $profile_version
 * @property string $status
 */
final class VerificationRequest extends Model
{
    use HasUuids;

    protected $table = 'organization_verification_requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['document_versions' => 'array', 'submitted_at' => 'immutable_datetime', 'locked_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
    }
}
