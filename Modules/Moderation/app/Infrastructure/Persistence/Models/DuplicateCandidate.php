<?php

namespace Modules\Moderation\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-LST-10: a listing pair whose similarity passed the threshold.
 *
 * @property string $id
 * @property string $listing_id
 * @property string $similar_listing_id
 * @property string|null $revision_id
 * @property string $score
 * @property array<string, mixed> $signals
 * @property string $status
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $claimed_by
 * @property CarbonImmutable|null $claim_expires_at
 * @property CarbonImmutable $created_at
 */
final class DuplicateCandidate extends Model
{
    use HasUuids;

    public const STATUS_OPEN = 'open';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_DISMISSED = 'dismissed';

    protected $table = 'moderation_duplicate_candidates';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['score' => 'decimal:4', 'signals' => 'array', 'decided_at' => 'immutable_datetime', 'claim_expires_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** FR-ADM-01 AC-4: the candidate is open with a reviewer until the claim expires. */
    public function hasLiveClaim(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->claimed_by !== null && $this->claim_expires_at !== null && $this->claim_expires_at->greaterThan($at);
    }
}
