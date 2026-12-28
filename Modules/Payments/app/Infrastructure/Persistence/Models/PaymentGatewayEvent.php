<?php

namespace Modules\Payments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only log of what a gateway told us, by callback or by a status
 * query (UC-49 A1). A repeated notification is stored once and flagged, so
 * a duplicate is processed only once and stays visible for reconciliation
 * (UC-26 ر2).
 *
 * @property string $id
 * @property string|null $payment_id
 * @property string $method
 * @property string $source
 * @property string|null $gateway_reference
 * @property string|null $reported_status
 * @property string|null $reported_amount
 * @property string|null $reported_currency
 * @property string $payload_hash
 * @property array<string, mixed> $payload
 * @property bool $duplicate
 * @property string $outcome
 * @property CarbonImmutable $received_at
 */
final class PaymentGatewayEvent extends Model
{
    use HasUuids;

    public const SOURCE_CALLBACK = 'callback';

    public const SOURCE_STATUS_QUERY = 'status_query';

    /** A staff member confirmed a manual transfer from the payer's receipt. */
    public const SOURCE_MANUAL_REVIEW = 'manual_review';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'duplicate' => 'boolean',
            'reported_amount' => 'decimal:2',
            'received_at' => 'immutable_datetime',
        ];
    }
}
