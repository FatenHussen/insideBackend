<?php

namespace Modules\Brokerage\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One offline instalment collected against a commission. A reversed
 * collection stays in the ledger with its reason and no longer counts.
 *
 * @property string $id
 * @property string $commission_id
 * @property string $amount
 * @property CarbonImmutable $collected_on
 * @property string $method_note
 * @property string $recorded_by
 * @property CarbonImmutable $recorded_at
 * @property CarbonImmutable|null $reversed_at
 * @property string|null $reversed_by
 * @property string|null $reversal_reason
 */
final class BrokerageCommissionCollection extends Model
{
    use HasUuids;

    protected $table = 'brokerage_commission_collections';

    protected $guarded = ['id'];

    public function isReversed(): bool
    {
        return $this->reversed_at !== null;
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'collected_on' => 'immutable_date',
            'recorded_at' => 'immutable_datetime',
            'reversed_at' => 'immutable_datetime',
        ];
    }
}
