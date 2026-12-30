<?php

namespace Modules\Listings\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * A property listing. The row holds the approved, publicly readable content;
 * what a publisher is writing lives in {@see ListingRevision}. Only a published
 * listing inside its availability window is publicly readable; hidden,
 * archived and expired listings are excluded from every public query rather
 * than deleted (FR-LST-04, FR-LST-07, FR-OFC-05).
 *
 * Three dimensions are kept apart (STATE_TRANSITIONS): `status` is the review
 * lifecycle, `hidden_at`/`hidden_reason` is visibility, and
 * `archived_at`/`archive_reason` plus the availability cycle is availability.
 *
 * @property string $id
 * @property string $reference
 * @property int|null $reference_number
 * @property string|null $legacy_reference
 * @property string $owner_user_id
 * @property string|null $organization_id
 * @property string $publisher_type
 * @property string|null $created_by_staff_id
 * @property string|null $property_type_id
 * @property string|null $purpose_id
 * @property string|null $region_id
 * @property string|null $neighborhood_id
 * @property string|null $title_ar
 * @property string|null $title_en
 * @property string|null $description
 * @property string|null $address_line
 * @property string|null $price_amount
 * @property string|null $price_currency
 * @property int|null $rooms
 * @property int|null $floor
 * @property string|null $furnishing
 * @property int|null $area_sqm
 * @property int|null $bathrooms
 * @property string $status
 * @property string|null $approved_revision_id
 * @property string|null $pending_revision_id
 * @property int $revision_counter
 * @property int $views_count
 * @property string|null $hidden_reason
 * @property string|null $archive_reason
 * @property string|null $last_decision_reason_code
 * @property string|null $last_decision_note
 * @property CarbonImmutable|null $first_submitted_at
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $hidden_at
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $featured_from
 * @property CarbonImmutable|null $featured_until
 * @property CarbonImmutable|null $availability_due_at
 * @property CarbonImmutable|null $availability_confirmed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Listing extends Model
{
    use HasUuids;

    /** Never submitted, or a first submission still being written. */
    public const STATUS_DRAFT = 'draft';

    /** First submission awaiting review; not yet public. */
    public const STATUS_PENDING_REVIEW = 'pending_review';

    /** Has approved public content (an edit may be pending meanwhile). */
    public const STATUS_PUBLISHED = 'published';

    /** First submission rejected; can be corrected and resubmitted. */
    public const STATUS_REJECTED = 'rejected';

    /** First submission returned for changes. */
    public const STATUS_CHANGES_REQUESTED = 'changes_requested';

    /** Legacy value kept for the read model; visibility now uses hidden_at. */
    public const STATUS_HIDDEN = 'hidden';

    public const STATUS_ARCHIVED = 'archived';

    public const PUBLISHER_OWNER = 'owner';

    public const PUBLISHER_OFFICE = 'office';

    public const HIDDEN_AVAILABILITY = 'availability';

    public const HIDDEN_SUBSCRIPTION = 'subscription';

    public const HIDDEN_MODERATION = 'moderation';

    /**
     * FR-OFC-05 AC-2: kept hidden because the office's package holds fewer
     * listings than it had; the office chooses which ones show.
     */
    public const HIDDEN_OVER_LIMIT = 'over_limit';

    /** The owner's own customer account is suspended (owner listings only). */
    public const HIDDEN_ACCOUNT = 'account';

    /** The office is suspended (office listings only). */
    public const HIDDEN_OFFICE_SUSPENDED = 'office_suspended';

    public const ARCHIVE_SOLD = 'sold';

    public const ARCHIVE_RENTED = 'rented';

    /** UC-11 / search screen: furnishing state is a fixed tri-state filter. */
    public const FURNISHING_FURNISHED = 'furnished';

    public const FURNISHING_SEMI_FURNISHED = 'semi_furnished';

    public const FURNISHING_UNFURNISHED = 'unfurnished';

    /** @var list<string> */
    public const FURNISHING_STATES = [
        self::FURNISHING_FURNISHED,
        self::FURNISHING_SEMI_FURNISHED,
        self::FURNISHING_UNFURNISHED,
    ];

    /** The first listing number: references read IN-10001, IN-10002, … */
    public const FIRST_REFERENCE_NUMBER = 10001;

    protected $guarded = ['id'];

    /**
     * The public image set: the approved revision's images. A pending edit's
     * new images stay out of public view until approval (FR-LST-05 AC-1).
     *
     * @return HasMany<ListingImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class, 'revision_id', 'approved_revision_id')->orderBy('display_order')->orderBy('id');
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'organization_id');
    }

    /** @return BelongsTo<PropertyType, $this> */
    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(PropertyType::class, 'property_type_id');
    }

    /** @return BelongsTo<PropertyPurpose, $this> */
    public function purpose(): BelongsTo
    {
        return $this->belongsTo(PropertyPurpose::class, 'purpose_id');
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    /** @return BelongsTo<Neighborhood, $this> */
    public function neighborhood(): BelongsTo
    {
        return $this->belongsTo(Neighborhood::class, 'neighborhood_id');
    }

    /** @return HasMany<ListingRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(ListingRevision::class, 'listing_id');
    }

    /** @return BelongsTo<ListingRevision, $this> */
    public function pendingRevision(): BelongsTo
    {
        return $this->belongsTo(ListingRevision::class, 'pending_revision_id');
    }

    /** @return BelongsTo<ListingRevision, $this> */
    public function approvedRevision(): BelongsTo
    {
        return $this->belongsTo(ListingRevision::class, 'approved_revision_id');
    }

    /** @return HasMany<ListingAttributeValue, $this> */
    public function attributeValues(): HasMany
    {
        return $this->hasMany(ListingAttributeValue::class, 'listing_id');
    }

    /**
     * The only scope a public caller may read: published, not hidden, not
     * archived, and still inside its availability window.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePubliclyVisible(Builder $query, ?CarbonImmutable $at = null): Builder
    {
        $at ??= CarbonImmutable::now();

        return $query->where('status', self::STATUS_PUBLISHED)
            ->whereNull('hidden_at')
            ->whereNull('archived_at')
            ->where(function (Builder $window) use ($at): void {
                $window->whereNull('expires_at')->orWhere('expires_at', '>', $at);
            });
    }

    /**
     * A listing number as printed or shared: the current «IN-» reference, or
     * the reference the listing had before numbering (e.g. LST-00123456), so
     * old links keep opening. Case-insensitive; references are upper case.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeWithReference(Builder $query, string $reference): Builder
    {
        $reference = mb_strtoupper(trim($reference));

        return $query->where(fn (Builder $match) => $match->where('reference', $reference)->orWhere('legacy_reference', $reference));
    }

    public function isPubliclyVisible(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->status === self::STATUS_PUBLISHED && $this->hidden_at === null && $this->archived_at === null
            && ($this->expires_at === null || $this->expires_at->greaterThan($at));
    }

    public function isFeatured(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->featured_until !== null && $this->featured_until->greaterThan($at)
            && ($this->featured_from === null || $this->featured_from->lessThanOrEqualTo($at));
    }

    public function isOfficeListing(): bool
    {
        return $this->publisher_type === self::PUBLISHER_OFFICE && $this->organization_id !== null;
    }

    protected function casts(): array
    {
        return [
            'reference_number' => 'integer',
            'price_amount' => 'decimal:4',
            'rooms' => 'integer',
            'floor' => 'integer',
            'area_sqm' => 'integer',
            'bathrooms' => 'integer',
            'revision_counter' => 'integer',
            'views_count' => 'integer',
            'first_submitted_at' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'hidden_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'featured_from' => 'immutable_datetime',
            'featured_until' => 'immutable_datetime',
            'availability_due_at' => 'immutable_datetime',
            'availability_confirmed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
