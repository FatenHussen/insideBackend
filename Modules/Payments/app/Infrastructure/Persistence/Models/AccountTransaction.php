<?php

namespace Modules\Payments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-ADM-13: a movement on a payer's account (an office, or an owner paying
 * for featuring). Every successful payment writes one `payment` entry, so the
 * statement of an office is its transactions in time order.
 *
 * @property string $id
 * @property string $payer_user_id
 * @property string|null $organization_id
 * @property string $payment_id
 * @property string $type
 * @property string $description_ar
 * @property string $description_en
 * @property string $amount_usd
 * @property string $amount_collected
 * @property string $collected_currency
 * @property CarbonImmutable $occurred_at
 */
final class AccountTransaction extends Model
{
    use HasUuids;

    public const TYPE_PAYMENT = 'payment';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'amount_usd' => 'decimal:4',
            'amount_collected' => 'decimal:2',
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
