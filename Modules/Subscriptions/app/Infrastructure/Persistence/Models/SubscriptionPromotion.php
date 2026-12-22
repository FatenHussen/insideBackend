<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $target_type
 * @property string $target_id
 * @property string $placement
 * @property string $source manual (FR-ADM-07) or paid (FR-OFC-09)
 * @property string|null $payment_id
 * @property string|null $purchased_by_user_id
 * @property string $reason
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string|null $created_by staff member for a manual promotion; null when paid
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancelled_by
 * @property string|null $cancellation_reason
 * @property CarbonImmutable|null $created_at
 */
final class SubscriptionPromotion extends Model
{
    use HasUuids;

    public const TARGET_ORGANIZATION = 'organization';

    /** FR-OFC-09 / UC-28: an office may promote one of its own listings. */
    public const TARGET_LISTING = 'listing';

    /** @var list<string> */
    public const TARGETS = [self::TARGET_ORGANIZATION, self::TARGET_LISTING];

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_PAID = 'paid';

    /** @var list<string> UC-43 A1: promotion appears on the home page and in search. */
    public const PLACEMENTS = ['home', 'search'];

    public const STATUSES = ['scheduled', 'active', 'ended', 'cancelled'];

    protected $guarded = ['*'];

    public function status(?CarbonImmutable $at = null): string
    {
        $at ??= CarbonImmutable::now();

        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            $at->lt($this->starts_at) => 'scheduled',
            $at->gte($this->ends_at) => 'ended',
            default => 'active',
        };
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInStatus(Builder $query, string $status, ?CarbonImmutable $at = null): Builder
    {
        $at ??= CarbonImmutable::now();

        return match ($status) {
            'cancelled' => $query->whereNotNull('cancelled_at'),
            'scheduled' => $query->whereNull('cancelled_at')->where('starts_at', '>', $at),
            'ended' => $query->whereNull('cancelled_at')->where('ends_at', '<=', $at),
            default => $query->whereNull('cancelled_at')->where('starts_at', '<=', $at)->where('ends_at', '>', $at),
        };
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
