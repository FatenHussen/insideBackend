<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A downgrade the office scheduled for its next renewal (D2, BR-30/UC-26).
 * Nothing changes on the running subscription: the renewal step applies the
 * target version, and the office picks which listings stay visible then.
 *
 * @property string $id
 * @property string $subscription_id
 * @property string $target_package_version_id
 * @property string $status
 * @property CarbonImmutable $effective_at
 * @property string $requested_by
 * @property list<string>|null $keep_listing_ids The listings the office chose to keep visible (Figma 1:15335)
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $applied_at
 * @property string|null $applied_subscription_id The renewal the downgrade became
 * @property CarbonImmutable|null $created_at
 * @property-read SubscriptionPackageVersion|null $targetVersion
 */
final class SubscriptionScheduledChange extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_APPLIED = 'applied';

    protected $guarded = ['id'];

    /** @return BelongsTo<SubscriptionPackageVersion, $this> */
    public function targetVersion(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPackageVersion::class, 'target_package_version_id');
    }

    protected function casts(): array
    {
        return [
            'keep_listing_ids' => 'array',
            'effective_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
