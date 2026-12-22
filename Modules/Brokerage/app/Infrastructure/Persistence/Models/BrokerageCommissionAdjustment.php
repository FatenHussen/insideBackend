<?php

namespace Modules\Brokerage\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A recorded correction of a commission amount, with its reason.
 *
 * @property string $id
 * @property string $commission_id
 * @property string $old_amount
 * @property string $new_amount
 * @property string $reason
 * @property string $adjusted_by
 * @property CarbonImmutable $adjusted_at
 */
final class BrokerageCommissionAdjustment extends Model
{
    use HasUuids;

    protected $table = 'brokerage_commission_adjustments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['old_amount' => 'decimal:4', 'new_amount' => 'decimal:4', 'adjusted_at' => 'immutable_datetime'];
    }
}
