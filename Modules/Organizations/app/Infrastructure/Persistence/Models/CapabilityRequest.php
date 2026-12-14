<?php

namespace Modules\Organizations\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One submission of a capability for review, with the exact document versions
 * it was submitted with and its single final decision.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $capability_type
 * @property int $submission_version
 * @property array<string, int> $document_versions
 * @property string $status
 * @property CarbonImmutable $submitted_at
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 */
final class CapabilityRequest extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const DECISION_APPROVED = 'approved';

    public const DECISION_REJECTED = 'rejected';

    public const DECISION_CHANGES_REQUESTED = 'changes_requested';

    protected $table = 'organization_capability_requests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'document_versions' => 'array',
            'submission_version' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
        ];
    }
}
