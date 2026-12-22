<?php

namespace Modules\Brokerage\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One append-only entry in an inquiry timeline: creation, a recontact by the
 * seeker, an assignment, a stage change, a staff note, or a deal/commission
 * event. It records who acted and when (FR-ADM-03).
 *
 * @property string $id
 * @property string $inquiry_id
 * @property string $type
 * @property string|null $from_stage
 * @property string|null $to_stage
 * @property string|null $channel
 * @property string|null $note
 * @property string $actor_type
 * @property string|null $actor_id
 * @property string|null $assigned_staff_id
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 */
final class BrokerageInquiryActivity extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const TYPE_CREATED = 'created';

    public const TYPE_RECONTACT = 'recontact';

    public const TYPE_ASSIGNED = 'assigned';

    public const TYPE_STAGE_CHANGED = 'stage_changed';

    public const TYPE_NOTE = 'note';

    public const TYPE_DEAL_RECORDED = 'deal_recorded';

    public const TYPE_COMMISSION_RECORDED = 'commission_recorded';

    public const TYPE_COMMISSION_COLLECTED = 'commission_collected';

    public const TYPE_COMMISSION_ADJUSTED = 'commission_adjusted';

    public const TYPE_COLLECTION_REVERSED = 'collection_reversed';

    public const ACTOR_CUSTOMER = 'customer';

    public const ACTOR_STAFF = 'staff';

    /** Automatic inquiry distribution (FR-ADM-03); actor_id is null. */
    public const ACTOR_SYSTEM = 'system';

    protected $table = 'brokerage_inquiry_activities';

    protected $guarded = ['id'];

    /**
     * Append one timeline entry for an inquiry.
     *
     * @param  array{from_stage?: string|null, to_stage?: string|null, channel?: string|null, note?: string|null, assigned_staff_id?: string|null}  $details
     */
    public static function record(BrokerageInquiry $inquiry, string $type, string $actorType, ?string $actorId, array $details = [], ?CarbonImmutable $at = null): self
    {
        $at ??= CarbonImmutable::now();

        $activity = new self;
        $activity->forceFill($details + [
            'inquiry_id' => $inquiry->id,
            'type' => $type,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'occurred_at' => $at,
        ]);
        $activity->save();

        return $activity;
    }

    /** @return BelongsTo<BrokerageInquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(BrokerageInquiry::class, 'inquiry_id');
    }

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
