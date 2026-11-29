<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Deduplication ledger for the seven-day, one-day and expiry notices
 * (FR-OFC-04). The unique subscription/kind pair makes a rerun of the scheduled
 * job a no-op instead of a repeated notification.
 *
 * @property string $id
 * @property string $subscription_id
 * @property string $notice_kind
 * @property CarbonImmutable $dispatched_at
 */
final class SubscriptionExpiryNotice extends Model
{
    use HasUuids;

    public const KIND_SEVEN_DAYS = 'seven_days';

    public const KIND_ONE_DAY = 'one_day';

    public const KIND_EXPIRED = 'expired';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dispatched_at' => 'immutable_datetime'];
    }
}
