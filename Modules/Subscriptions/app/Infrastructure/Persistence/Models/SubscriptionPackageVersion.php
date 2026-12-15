<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable commercial conditions of a package at one point in time. Editing a
 * package publishes a new version instead of mutating this row, which is what
 * keeps an active subscription on its original terms (FR-ADM-05 AC-2).
 *
 * @property string $id
 * @property string $package_id
 * @property int $version_number
 * @property string $name_ar
 * @property string $name_en
 * @property string|null $description_ar
 * @property string|null $description_en
 * @property string|null $tagline_ar
 * @property string|null $tagline_en
 * @property string $price_amount
 * @property string $price_currency
 * @property int $duration_days
 * @property int $listing_limit
 * @property int $featured_credit
 * @property int $social_publication_quota
 * @property bool $includes_verified_badge
 * @property bool $includes_search_priority
 * @property bool $trial_available
 * @property string $status
 * @property CarbonImmutable|null $published_at
 */
final class SubscriptionPackageVersion extends Model
{
    use HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_RETIRED = 'retired';

    protected $guarded = ['id', 'package_id', 'version_number', 'status', 'published_at', 'created_by'];

    /** @return BelongsTo<SubscriptionPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPackage::class, 'package_id');
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /**
     * The entitlement conditions frozen onto a subscription at activation.
     *
     * @return array<string, mixed>
     */
    public function entitlementSnapshot(): array
    {
        return [
            'package_id' => $this->package_id,
            'package_version_id' => $this->id,
            'version_number' => $this->version_number,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'price_amount' => $this->price_amount,
            'price_currency' => $this->price_currency,
            'duration_days' => $this->duration_days,
            'listing_limit' => $this->listing_limit,
            'featured_credit' => $this->featured_credit,
            'social_publication_quota' => $this->social_publication_quota,
            'includes_verified_badge' => $this->includes_verified_badge,
            'includes_search_priority' => $this->includes_search_priority,
        ];
    }

    protected function casts(): array
    {
        return [
            'price_amount' => 'decimal:4',
            'version_number' => 'integer',
            'duration_days' => 'integer',
            'listing_limit' => 'integer',
            'featured_credit' => 'integer',
            'social_publication_quota' => 'integer',
            'includes_verified_badge' => 'boolean',
            'includes_search_priority' => 'boolean',
            'trial_available' => 'boolean',
            'published_at' => 'immutable_datetime',
        ];
    }
}
