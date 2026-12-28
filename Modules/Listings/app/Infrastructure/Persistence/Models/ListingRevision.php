<?php

namespace Modules\Listings\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of a listing's content. A draft is editable; once submitted the
 * payload is frozen, and the decision is recorded on it. The approved revision
 * remains the public content until a later revision is approved.
 *
 * @phpstan-type Payload array{
 *     property_type_id?: string|null, purpose_id?: string|null, region_id?: string|null, neighborhood_id?: string|null,
 *     title_ar?: string|null, title_en?: string|null, description?: string|null, address_line?: string|null,
 *     price_amount?: string|null, price_currency?: string|null, rooms?: int|null, floor?: int|null,
 *     furnishing?: string|null, area_sqm?: int|null, bathrooms?: int|null,
 *     attributes?: array<string, mixed>
 * }
 *
 * @property string $id
 * @property string $listing_id
 * @property int $revision_number
 * @property string $status
 * @property bool $feature_on_approval
 * @property Payload $payload
 * @property int|null $wizard_step
 * @property string $created_by_user_id
 * @property string|null $brokerage_consent_id
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $decided_at
 * @property string|null $decided_by
 * @property string|null $decision_reason_code
 * @property string|null $decision_note
 * @property CarbonImmutable $created_at
 */
final class ListingRevision extends Model
{
    use HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CHANGES_REQUESTED = 'changes_requested';

    /** An approved revision replaced by a newer approved one. */
    public const STATUS_SUPERSEDED = 'superseded';

    /** Fields a publisher writes in the details step (FR-LST-01 AC-1). */
    public const CONTENT_FIELDS = [
        'property_type_id', 'purpose_id', 'region_id', 'neighborhood_id', 'title_ar', 'title_en', 'description',
        'address_line', 'price_amount', 'price_currency', 'rooms', 'floor', 'furnishing', 'area_sqm', 'bathrooms',
    ];

    /** The wizard has four steps: type and purpose, details, images, review. */
    public const WIZARD_STEPS = 4;

    protected $guarded = ['id'];

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    /** @return HasMany<ListingImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ListingImage::class, 'revision_id')->orderBy('display_order')->orderBy('id');
    }

    public function isEditable(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'feature_on_approval' => 'boolean',
            'revision_number' => 'integer',
            'wizard_step' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
