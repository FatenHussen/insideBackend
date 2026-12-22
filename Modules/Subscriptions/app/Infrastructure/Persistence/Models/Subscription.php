<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An office subscription running under a frozen entitlement snapshot. Trial and
 * manual activation share this record; the origin distinguishes them, and the
 * snapshot columns are the authoritative limits rather than the live package
 * version (FR-OFC-02, FR-OFC-03, FR-ADM-07).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $package_version_id
 * @property string $origin
 * @property string $status
 * @property array<string, mixed> $package_snapshot
 * @property int $listing_limit
 * @property int $featured_credit
 * @property int $social_publication_quota
 * @property bool $includes_verified_badge
 * @property bool $includes_search_priority
 * @property CarbonImmutable|null $starts_at
 * @property CarbonImmutable|null $ends_at
 * @property CarbonImmutable|null $activated_at
 * @property CarbonImmutable|null $expired_at
 * @property CarbonImmutable|null $cancelled_at
 */
final class Subscription extends Model
{
    use HasUuids;

    public const ORIGIN_TRIAL = 'trial';

    public const ORIGIN_MANUAL = 'manual';

    /** Bought online and confirmed by the payment gateway (D2, UC-26). */
    public const ORIGIN_PAID = 'paid';

    /** Scheduled before the launch date; it starts on launch day (BR-14). */
    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const FEATURE_FEATURED_LISTING = 'featured_listing';

    public const FEATURE_SOCIAL_PUBLICATION = 'social_publication';

    protected $guarded = ['id'];

    /** @return BelongsTo<SubscriptionPackageVersion, $this> */
    public function packageVersion(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPackageVersion::class, 'package_version_id');
    }

    /** @return HasMany<SubscriptionFeatureUsage, $this> */
    public function featureUsages(): HasMany
    {
        return $this->hasMany(SubscriptionFeatureUsage::class, 'subscription_id');
    }

    /** @return HasMany<SubscriptionEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class, 'subscription_id');
    }

    /**
     * The downgrade waiting for this subscription's renewal, if any (D2).
     * SubscriptionChanges keeps at most one pending per subscription.
     *
     * @return HasOne<SubscriptionScheduledChange, $this>
     */
    public function pendingChange(): HasOne
    {
        return $this->hasOne(SubscriptionScheduledChange::class, 'subscription_id')
            ->where('status', SubscriptionScheduledChange::STATUS_PENDING);
    }

    /**
     * Entitlement is live only while the subscription is active and inside its
     * period. A scheduled prelaunch subscription grants nothing yet.
     */
    public function grantsEntitlement(?CarbonImmutable $at = null): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }
        $at ??= CarbonImmutable::now();

        return ! ($this->starts_at !== null && $at->lessThan($this->starts_at))
            && ! ($this->ends_at !== null && $at->greaterThanOrEqualTo($this->ends_at));
    }

    /** Total units of a feature consumed under this subscription and not returned. */
    public function consumedUnits(string $feature): int
    {
        return (int) $this->featureUsages()->where('feature', $feature)->whereNull('reversed_at')->sum('quantity');
    }

    public function allowanceFor(string $feature): int
    {
        return match ($feature) {
            self::FEATURE_FEATURED_LISTING => $this->featured_credit,
            self::FEATURE_SOCIAL_PUBLICATION => $this->social_publication_quota,
            default => 0,
        };
    }

    public function remainingUnits(string $feature): int
    {
        return max(0, $this->allowanceFor($feature) - $this->consumedUnits($feature));
    }

    protected function casts(): array
    {
        return [
            'package_snapshot' => 'array',
            'listing_limit' => 'integer',
            'featured_credit' => 'integer',
            'social_publication_quota' => 'integer',
            'includes_verified_badge' => 'boolean',
            'includes_search_priority' => 'boolean',
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'activated_at' => 'immutable_datetime',
            'expired_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
