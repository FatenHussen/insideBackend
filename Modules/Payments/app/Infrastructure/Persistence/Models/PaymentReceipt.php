<?php

namespace Modules\Payments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-PAY-04 AC-1: number, date, item, USD price, exchange rate, amount
 * collected and gateway reference, issued once per successful payment.
 *
 * @property string $id
 * @property string $payment_id
 * @property string $number
 * @property CarbonImmutable $issued_at
 * @property string $item_ar
 * @property string $item_en
 * @property string $price_usd
 * @property string $discount_usd
 * @property string $amount_usd
 * @property string $exchange_rate
 * @property string $amount_collected
 * @property string $collected_currency
 * @property string $method
 * @property string|null $gateway_reference
 */
final class PaymentReceipt extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'issued_at' => 'immutable_datetime',
            'price_usd' => 'decimal:4',
            'discount_usd' => 'decimal:4',
            'amount_usd' => 'decimal:4',
            'exchange_rate' => 'decimal:10',
            'amount_collected' => 'decimal:2',
        ];
    }
}
