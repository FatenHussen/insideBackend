<?php

namespace Modules\Investments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Modules\Investments\Infrastructure\Persistence\Models\Concerns\HasSequentialReference;

/**
 * FR-INV-05: a seeker's registered interest in an opportunity, with the
 * disclaimer version they acknowledged. It reaches INSIDE only; the publishing
 * company has no read path to it (INS-ROL-105). No money is collected.
 *
 * @property string $id
 * @property string|null $reference
 * @property int|null $reference_number
 * @property string $opportunity_id
 * @property string $user_id
 * @property string|null $expected_amount
 * @property string $currency
 * @property string $disclaimer_version_id
 * @property CarbonImmutable $acknowledged_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Interest extends Model
{
    use HasSequentialReference;
    use HasUuids;

    public const REFERENCE_PREFIX = 'INT-';

    protected $table = 'investment_interests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'expected_amount' => 'decimal:4',
            'reference_number' => 'integer',
            'acknowledged_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
