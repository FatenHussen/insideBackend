<?php

namespace Modules\Organizations\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A verified office's request to change the name or registration number on
 * its page (Figma 1:16180), waiting for a reviewer.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $requested_by
 * @property array{commercial_name?: string, commercial_registration_number?: string|null} $changes
 * @property string $status
 * @property string|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decision_reason
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class OrganizationProfileChange extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    /** Replaced by a newer request before a reviewer decided it. */
    public const STATUS_SUPERSEDED = 'superseded';

    public const STATUSES = [self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_REJECTED, self::STATUS_SUPERSEDED];

    /** The fields that wait for review; everything else on the page changes at once. */
    public const REVIEWED_FIELDS = ['commercial_name', 'commercial_registration_number'];

    protected $table = 'organization_profile_changes';

    protected $guarded = ['id'];

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
