<?php

namespace Modules\Brokerage\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The commission on a deal, entered manually and collected offline (BR-05).
 *
 * Collections are recorded as instalments in a ledger and a collection can be
 * reversed with a reason; the amount can be corrected with a reason
 * (business decision 2026-12-22). `collected_amount` is the sum of the
 * collections that are not reversed, and the status follows from it:
 * `due` (nothing collected), `partially_collected`, `collected` (in full).
 *
 * @property string $id
 * @property string $deal_id
 * @property string $inquiry_id
 * @property string $responsible_staff_id
 * @property string $amount
 * @property string $collected_amount
 * @property string $currency
 * @property string $status
 * @property string $recorded_by
 * @property CarbonImmutable $recorded_at
 * @property CarbonImmutable|null $collected_at
 * @property string|null $collected_by
 * @property string|null $collection_method_note
 * @property CarbonImmutable|null $collection_recorded_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class BrokerageCommission extends Model
{
    use HasUuids;

    public const STATUS_DUE = 'due';

    public const STATUS_PARTIALLY_COLLECTED = 'partially_collected';

    public const STATUS_COLLECTED = 'collected';

    protected $table = 'brokerage_commissions';

    protected $guarded = ['id'];

    /** @return BelongsTo<BrokerageDeal, $this> */
    public function deal(): BelongsTo
    {
        return $this->belongsTo(BrokerageDeal::class, 'deal_id');
    }

    public function isCollected(): bool
    {
        return $this->status === self::STATUS_COLLECTED;
    }

    /** The amount still to collect, as an exact decimal string. */
    public function remainingAmount(): string
    {
        return bcsub((string) $this->amount, (string) $this->collected_amount, 4);
    }

    /** The status that follows from the amount and what has been collected. */
    public static function statusFor(string $amount, string $collected): string
    {
        if (bccomp($collected, '0', 4) <= 0) {
            return self::STATUS_DUE;
        }

        return bccomp($collected, $amount, 4) >= 0 ? self::STATUS_COLLECTED : self::STATUS_PARTIALLY_COLLECTED;
    }

    /** @return HasMany<BrokerageCommissionCollection, $this> */
    public function collections(): HasMany
    {
        return $this->hasMany(BrokerageCommissionCollection::class, 'commission_id')->orderBy('recorded_at')->orderBy('id');
    }

    /** @return HasMany<BrokerageCommissionAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(BrokerageCommissionAdjustment::class, 'commission_id')->orderBy('adjusted_at')->orderBy('id');
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'collected_amount' => 'decimal:4',
            'recorded_at' => 'immutable_datetime',
            'collected_at' => 'immutable_date',
            'collection_recorded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
