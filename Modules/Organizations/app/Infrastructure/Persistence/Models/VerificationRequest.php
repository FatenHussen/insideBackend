<?php

namespace Modules\Organizations\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An office's submission for verification. While it is pending, locked_by
 * and locked_at are the reviewer who opened it and when (FR-ADM-01 AC-4);
 * once decided they record who decided it.
 *
 * @property string $id
 * @property string $organization_id
 * @property int $submission_version
 * @property int $profile_version
 * @property string $status
 * @property string|null $locked_by
 * @property CarbonImmutable|null $locked_at
 * @property CarbonImmutable $submitted_at
 * @property CarbonImmutable|null $decided_at
 */
final class VerificationRequest extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    /** How long opening a request keeps other reviewers out, as for listing reviews. */
    public const CLAIM_MINUTES = 15;

    protected $table = 'organization_verification_requests';

    protected $guarded = ['id'];

    public function claimExpiresAt(): ?CarbonImmutable
    {
        if ($this->status !== self::STATUS_PENDING || $this->locked_by === null || $this->locked_at === null) {
            return null;
        }

        return $this->locked_at->addMinutes(self::CLAIM_MINUTES);
    }

    public function hasLiveClaim(?CarbonImmutable $at = null): bool
    {
        $expiresAt = $this->claimExpiresAt();

        return $expiresAt !== null && $expiresAt->greaterThan($at ?? CarbonImmutable::now());
    }

    /** AC-3: review time from submission to decision. */
    public function reviewSeconds(): ?int
    {
        return $this->decided_at === null ? null : max(0, $this->decided_at->getTimestamp() - $this->submitted_at->getTimestamp());
    }

    protected function casts(): array
    {
        return ['document_versions' => 'array', 'submitted_at' => 'immutable_datetime', 'locked_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime'];
    }
}
