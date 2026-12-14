<?php

namespace Modules\Brokerage\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The commission on a deal, entered manually and collected offline (BR-05).
 * It moves once from `due` to `collected`; corrections, partial collection and
 * reversals are not implemented until a policy exists (STATE_TRANSITIONS).
 *
 * @property string $id
 * @property string $deal_id
 * @property string $inquiry_id
 * @property string $responsible_staff_id
 * @property string $amount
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

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'recorded_at' => 'immutable_datetime',
            'collected_at' => 'immutable_date',
            'collection_recorded_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
