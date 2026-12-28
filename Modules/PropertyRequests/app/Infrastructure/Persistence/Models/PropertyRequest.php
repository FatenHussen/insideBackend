<?php

namespace Modules\PropertyRequests\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/**
 * A seeker's property request (FR-REQ-01). Private to INSIDE (BR-06/07): it is
 * never exposed to offices or the public.
 *
 * Lifecycle (STATE_TRANSITIONS "Requests and offers"):
 * pending_review → searching → offers_received → viewing, with rejected and
 * closed as terminal states. A merged duplicate is `closed` with closure
 * reason `merged` and a `merged_into_id` link (GAP-003).
 *
 * @property string $id
 * @property string $reference
 * @property int|null $reference_number
 * @property string $seeker_user_id
 * @property string $purpose_id
 * @property string $property_type_id
 * @property string|null $region_id
 * @property string|null $neighborhood_id
 * @property string $budget_min
 * @property string $budget_max
 * @property string $budget_currency
 * @property int|null $rooms
 * @property int|null $area_sqm
 * @property int|null $floor
 * @property string|null $finishing
 * @property string|null $furnishing
 * @property string|null $legal_status
 * @property string|null $description
 * @property int|null $rent_duration_months
 * @property string $status
 * @property string|null $rejection_reason_code
 * @property string|null $rejection_note
 * @property string|null $closure_reason
 * @property string|null $closure_note
 * @property string|null $closed_by_type
 * @property string|null $merged_into_id
 * @property string|null $assigned_staff_id
 * @property CarbonImmutable|null $assigned_at
 * @property string|null $accepted_by
 * @property CarbonImmutable|null $accepted_at
 * @property string|null $rejected_by
 * @property CarbonImmutable|null $rejected_at
 * @property CarbonImmutable|null $first_offer_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable|null $continuation_asked_at
 * @property CarbonImmutable|null $no_response_flagged_at
 * @property CarbonImmutable|null $responses_acknowledged_at
 * @property CarbonImmutable|null $seeker_hidden_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User|null $seeker
 * @property-read StaffUser|null $assignedStaff
 * @property-read PropertyRequest|null $mergedInto
 */
final class PropertyRequest extends Model
{
    use HasUuids;

    public const STATUS_PENDING_REVIEW = 'pending_review';

    /** Shown to the seeker as "نبحث لك". */
    public const STATUS_SEARCHING = 'searching';

    public const STATUS_OFFERS_RECEIVED = 'offers_received';

    public const STATUS_VIEWING = 'viewing';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_REJECTED = 'rejected';

    /**
     * FR-REQ-02 AC-1: open is every state except closed and rejected.
     *
     * @var list<string>
     */
    public const OPEN_STATUSES = [
        self::STATUS_PENDING_REVIEW,
        self::STATUS_SEARCHING,
        self::STATUS_OFFERS_RECEIVED,
        self::STATUS_VIEWING,
    ];

    /**
     * Accepted and still open: the states that have matches and receive offers.
     *
     * @var list<string>
     */
    public const ACCEPTED_STATUSES = [
        self::STATUS_SEARCHING,
        self::STATUS_OFFERS_RECEIVED,
        self::STATUS_VIEWING,
    ];

    /** FR-REQ-02: at most three open requests per seeker (BR-09). */
    public const MAX_OPEN_PER_SEEKER = 3;

    public const CLOSURE_FOUND_VIA_INSIDE = 'found_via_inside';

    public const CLOSURE_FOUND_ELSEWHERE = 'found_elsewhere';

    public const CLOSURE_NO_LONGER_SEARCHING = 'no_longer_searching';

    /** GAP-003: a duplicate merged into another request of the same seeker. */
    public const CLOSURE_MERGED = 'merged';

    /** FR-AUTH-07: closed by the system when the seeker deleted their account. */
    public const CLOSURE_ACCOUNT_DELETED = 'account_deleted';

    /**
     * FR-REQ-03 AC-4: the reasons a seeker (or the follow-up employee closing
     * on their behalf, UC-38 step 7) may give.
     *
     * @var list<string>
     */
    public const USER_CLOSURE_REASONS = [
        self::CLOSURE_FOUND_VIA_INSIDE,
        self::CLOSURE_FOUND_ELSEWHERE,
        self::CLOSURE_NO_LONGER_SEARCHING,
    ];

    /**
     * UC-37 A1 lists example rejection reasons ending in "…"; `other` with a
     * note covers the open tail.
     *
     * @var list<string>
     */
    public const REJECTION_REASONS = ['not_serious', 'incomplete_data', 'out_of_coverage', 'duplicate', 'unrealistic_budget', 'other'];

    /**
     * The wording the seeker sees for each rejection reason, in the
     * notification and on the request card (FR-REQ-03 AC-2).
     *
     * @var array<string, array{ar: string, en: string}>
     */
    public const REJECTION_LABELS = [
        'not_serious' => ['ar' => 'طلب غير جاد', 'en' => 'Not a serious request'],
        'incomplete_data' => ['ar' => 'بيانات ناقصة', 'en' => 'Incomplete details'],
        'out_of_coverage' => ['ar' => 'خارج النطاق الجغرافي', 'en' => 'Outside our coverage area'],
        'duplicate' => ['ar' => 'طلب مكرر', 'en' => 'Duplicate request'],
        'unrealistic_budget' => ['ar' => 'الميزانية أقل بكثير من أسعار المنطقة', 'en' => 'Budget far below prices in the area'],
        'other' => ['ar' => 'سبب آخر', 'en' => 'Other reason'],
    ];

    /**
     * The app's progress stages (قيد المراجعة → نبحث لك → وصلتك عروض → معاينة
     * → مغلق). Only `pending_review` is named differently from its status.
     *
     * @var array<string, string>
     */
    public const STAGES = [
        self::STATUS_PENDING_REVIEW => 'under_review',
        self::STATUS_SEARCHING => 'searching',
        self::STATUS_OFFERS_RECEIVED => 'offers_received',
        self::STATUS_VIEWING => 'viewing',
        self::STATUS_CLOSED => 'closed',
        self::STATUS_REJECTED => 'rejected',
    ];

    /**
     * Finishing (إكساء) codes. The SRS names the field without a value list;
     * these four common Syrian market grades are an engineering default.
     *
     * @var list<string>
     */
    public const FINISHING_STATES = ['super_deluxe', 'deluxe', 'standard', 'unfinished'];

    /** @var list<string> */
    public const FURNISHING_STATES = ['furnished', 'semi_furnished', 'unfurnished'];

    /** @var list<string> */
    public const CURRENCIES = ['SYP', 'USD'];

    /**
     * UC-13: the criteria whose change on an accepted request sends it back to review.
     *
     * @var list<string>
     */
    public const BASIC_FIELDS = ['purpose_id', 'property_type_id', 'region_id', 'neighborhood_id', 'budget_min', 'budget_max', 'budget_currency'];

    public const CLOSED_BY_SEEKER = 'seeker';

    public const CLOSED_BY_STAFF = 'staff';

    public const CLOSED_BY_SYSTEM = 'system';

    /**
     * The seeker may hide («حذف», screen 1:10385) only a request that is over.
     *
     * @var list<string>
     */
    public const SEEKER_HIDEABLE_STATUSES = [self::STATUS_REJECTED, self::STATUS_CLOSED];

    protected $table = 'property_requests';

    protected $guarded = ['id'];

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function isAccepted(): bool
    {
        return in_array($this->status, self::ACCEPTED_STATUSES, true);
    }

    public function hasPendingContinuationQuestion(): bool
    {
        return $this->continuation_asked_at !== null && $this->isOpen();
    }

    /** «REQ-0148»: the sequence number padded to at least four digits. */
    public static function referenceFor(int $number): string
    {
        return 'REQ-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
    }

    public function isHideableBySeeker(): bool
    {
        return in_array($this->status, self::SEEKER_HIDEABLE_STATUSES, true);
    }

    public function stage(): string
    {
        return self::STAGES[$this->status] ?? $this->status;
    }

    /**
     * An unknown code reads as "other" so a reason added later never leaves
     * the seeker without wording.
     *
     * @return array{ar: string, en: string}
     */
    public static function rejectionLabel(?string $reasonCode): array
    {
        return self::REJECTION_LABELS[$reasonCode ?? 'other'] ?? self::REJECTION_LABELS['other'];
    }

    /**
     * FR-REQ-06 AC-1: an edit, an offer response or a newly sent offer is
     * activity. It restarts the 30-day clock and clears a pending question
     * and the no-response mark. The caller saves the row.
     */
    public function recordActivity(CarbonImmutable $at): void
    {
        $this->forceFill([
            'last_activity_at' => $at,
            'continuation_asked_at' => null,
            'no_response_flagged_at' => null,
        ]);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    /**
     * The requests a seeker still sees: everything they have not hidden.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleToSeeker(Builder $query): Builder
    {
        return $query->whereNull('seeker_hidden_at');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAccepted(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACCEPTED_STATUSES);
    }

    /** @return BelongsTo<User, $this> */
    public function seeker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seeker_user_id');
    }

    /** @return BelongsTo<StaffUser, $this> */
    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'assigned_staff_id');
    }

    /** @return BelongsTo<PropertyRequest, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    /** @return HasMany<PropertyRequestEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(PropertyRequestEvent::class, 'request_id');
    }

    /** @return HasMany<PropertyRequestOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(PropertyRequestOffer::class, 'request_id');
    }

    /** @return HasMany<PropertyRequestMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(PropertyRequestMatch::class, 'request_id');
    }

    protected function casts(): array
    {
        return [
            'budget_min' => 'decimal:4',
            'budget_max' => 'decimal:4',
            'rooms' => 'integer',
            'area_sqm' => 'integer',
            'floor' => 'integer',
            'rent_duration_months' => 'integer',
            'assigned_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'rejected_at' => 'immutable_datetime',
            'first_offer_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'continuation_asked_at' => 'immutable_datetime',
            'no_response_flagged_at' => 'immutable_datetime',
            'responses_acknowledged_at' => 'immutable_datetime',
            'seeker_hidden_at' => 'immutable_datetime',
            'reference_number' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
