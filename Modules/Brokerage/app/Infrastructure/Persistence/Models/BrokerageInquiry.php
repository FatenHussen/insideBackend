<?php

namespace Modules\Brokerage\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * A seeker's inquiry on an owner listing (FR-SRCH-06, UC-09), followed up by
 * the INSIDE team through the FR-ADM-03 stages. Stages move strictly forward
 * one step at a time; `deal` and `closed_without_deal` are terminal.
 *
 * @property string $id
 * @property string $seeker_user_id
 * @property string $listing_id
 * @property string $listing_reference
 * @property string $channel
 * @property string $stage
 * @property string|null $assigned_staff_id
 * @property CarbonImmutable|null $assigned_at
 * @property string|null $open_key
 * @property int $contact_count
 * @property CarbonImmutable $last_contacted_at
 * @property CarbonImmutable $stage_changed_at
 * @property CarbonImmutable|null $closed_at
 * @property string|null $close_reason
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User|null $seeker
 * @property-read Listing|null $listing
 * @property-read StaffUser|null $assignedStaff
 * @property-read BrokerageDeal|null $deal
 * @property-read BrokerageCommission|null $commission
 */
final class BrokerageInquiry extends Model
{
    use HasUuids;

    public const STAGE_NEW = 'new';

    public const STAGE_CONTACTED = 'contacted';

    public const STAGE_VIEWING = 'viewing';

    public const STAGE_NEGOTIATION = 'negotiation';

    public const STAGE_DEAL = 'deal';

    public const STAGE_CLOSED_WITHOUT_DEAL = 'closed_without_deal';

    /** The forward sequence; each stage may only advance to the next one. */
    public const STAGE_SEQUENCE = [
        self::STAGE_NEW,
        self::STAGE_CONTACTED,
        self::STAGE_VIEWING,
        self::STAGE_NEGOTIATION,
        self::STAGE_DEAL,
    ];

    /** @var list<string> */
    public const TERMINAL_STAGES = [self::STAGE_DEAL, self::STAGE_CLOSED_WITHOUT_DEAL];

    public const CHANNEL_CALL = 'call';

    public const CHANNEL_WHATSAPP = 'whatsapp';

    /** @var list<string> */
    public const CHANNELS = [self::CHANNEL_CALL, self::CHANNEL_WHATSAPP];

    protected $table = 'brokerage_inquiries';

    protected $guarded = ['id'];

    /** The uniqueness key held while an inquiry is open. */
    public static function openKeyFor(string $seekerId, string $listingId): string
    {
        return $seekerId.':'.$listingId;
    }

    public function isTerminal(): bool
    {
        return in_array($this->stage, self::TERMINAL_STAGES, true);
    }

    /** The single stage this inquiry may advance to, or null when terminal. */
    public function nextStage(): ?string
    {
        $position = array_search($this->stage, self::STAGE_SEQUENCE, true);
        if ($position === false || ! isset(self::STAGE_SEQUENCE[$position + 1])) {
            return null;
        }

        return self::STAGE_SEQUENCE[$position + 1];
    }

    /** @return BelongsTo<User, $this> */
    public function seeker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seeker_user_id');
    }

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    /** @return BelongsTo<StaffUser, $this> */
    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'assigned_staff_id');
    }

    /** @return HasMany<BrokerageInquiryActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(BrokerageInquiryActivity::class, 'inquiry_id')->orderBy('occurred_at')->orderBy('created_at');
    }

    /** @return HasOne<BrokerageDeal, $this> */
    public function deal(): HasOne
    {
        return $this->hasOne(BrokerageDeal::class, 'inquiry_id');
    }

    /** @return HasOne<BrokerageCommission, $this> */
    public function commission(): HasOne
    {
        return $this->hasOne(BrokerageCommission::class, 'inquiry_id');
    }

    protected function casts(): array
    {
        return [
            'contact_count' => 'integer',
            'assigned_at' => 'immutable_datetime',
            'last_contacted_at' => 'immutable_datetime',
            'stage_changed_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
