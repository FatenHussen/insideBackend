<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-ADM-14 / UC-51: one submitted project, progress update, opportunity or
 * opportunity completion update in the investments review queue, with its
 * time-limited claim and its single final decision.
 *
 * @property string $id
 * @property string $subject_type
 * @property string $subject_id
 * @property int $submission_version
 * @property string|null $project_id
 * @property string|null $opportunity_id
 * @property string $status
 * @property CarbonImmutable $submitted_at
 * @property string|null $claimed_by
 * @property string|null $claim_token
 * @property CarbonImmutable|null $claim_expires_at
 * @property string|null $decision
 * @property string|null $decision_reason
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property int|null $review_seconds
 */
final class ReviewTask extends Model
{
    use HasUuids;

    public const SUBJECT_PROJECT = 'project';

    public const SUBJECT_PROGRESS_UPDATE = 'progress_update';

    public const SUBJECT_OPPORTUNITY = 'opportunity';

    public const SUBJECT_COMPLETION_UPDATE = 'opportunity_completion_update';

    public const SUBJECTS = [self::SUBJECT_PROJECT, self::SUBJECT_PROGRESS_UPDATE, self::SUBJECT_OPPORTUNITY, self::SUBJECT_COMPLETION_UPDATE];

    public const STATUS_OPEN = 'open';

    public const STATUS_DECIDED = 'decided';

    public const DECISION_APPROVE = 'approve';

    public const DECISION_REJECT = 'reject';

    public const DECISION_CHANGES = 'request_changes';

    public const CLAIM_MINUTES = 15;

    protected $table = 'investment_review_tasks';

    protected $guarded = ['id'];

    protected $hidden = ['claim_token'];

    public function isClaimedBy(string $staffId, ?CarbonImmutable $at = null): bool
    {
        return $this->claimed_by === $staffId && $this->hasLiveClaim($at);
    }

    public function hasLiveClaim(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->claimed_by !== null && $this->claim_expires_at !== null && $this->claim_expires_at->greaterThan($at);
    }

    protected function casts(): array
    {
        return [
            'submission_version' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'claim_expires_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'review_seconds' => 'integer',
        ];
    }
}
