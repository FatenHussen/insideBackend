<?php

namespace Modules\Brokerage\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A deal closed on an inquiry (UC-39 step 4). The value is stored exactly as
 * entered; the terms version the owner accepted for the listing is recorded
 * when known, but no commission percentage is ever derived from it.
 *
 * @property string $id
 * @property string $inquiry_id
 * @property string $listing_id
 * @property string $responsible_staff_id
 * @property string $recorded_by
 * @property string $deal_value
 * @property string $currency
 * @property CarbonImmutable $deal_date
 * @property string|null $terms_version_id
 * @property int|null $terms_version_number
 * @property string|null $note
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read BrokerageCommission|null $commission
 */
final class BrokerageDeal extends Model
{
    use HasUuids;

    /** @var list<string> */
    public const CURRENCIES = ['SYP', 'USD'];

    protected $table = 'brokerage_deals';

    protected $guarded = ['id'];

    /** @return BelongsTo<BrokerageInquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(BrokerageInquiry::class, 'inquiry_id');
    }

    /** @return HasOne<BrokerageCommission, $this> */
    public function commission(): HasOne
    {
        return $this->hasOne(BrokerageCommission::class, 'deal_id');
    }

    protected function casts(): array
    {
        return [
            'deal_value' => 'decimal:4',
            'deal_date' => 'immutable_date',
            'terms_version_number' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
