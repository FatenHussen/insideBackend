<?php

namespace Modules\Moderation\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One item in a review queue (FR-ADM-01), with its time-limited claim (AC-4)
 * and its single final decision.
 *
 * @property string $id
 * @property string $subject_type
 * @property string $subject_id
 * @property string $listing_id
 * @property string $queue
 * @property string $status
 * @property CarbonImmutable $submitted_at
 * @property string|null $claimed_by
 * @property string|null $claim_token
 * @property CarbonImmutable|null $claim_expires_at
 * @property string|null $decision
 * @property string|null $reason_code
 * @property string|null $reason_note
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property int|null $review_seconds
 */
final class ReviewTask extends Model
{
    use HasUuids;

    public const SUBJECT_LISTING_REVISION = 'listing_revision';

    public const QUEUE_NEW = 'new';

    public const QUEUE_EDITED = 'edited';

    public const STATUS_OPEN = 'open';

    public const STATUS_DECIDED = 'decided';

    /** The revision was superseded or withdrawn before a decision. */
    public const STATUS_CANCELLED = 'cancelled';

    public const DECISION_APPROVE = 'approve';

    public const DECISION_REJECT = 'reject';

    public const DECISION_CHANGES = 'request_changes';

    /** Claim duration; an expired claim can be taken by another reviewer. */
    public const CLAIM_MINUTES = 15;

    protected $table = 'moderation_review_tasks';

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
            'submitted_at' => 'immutable_datetime',
            'claim_expires_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'review_seconds' => 'integer',
        ];
    }
}
