<?php

namespace Modules\Payments\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One checkout (FR-PAY-01..04): what is bought, the USD price and the
 * gateway-currency amount fixed at checkout, and the gateway's verdict.
 * Nothing is activated before the gateway confirms; fulfilment is recorded
 * here once the owning module applied it.
 *
 * @property string $id
 * @property string $reference
 * @property string $payer_user_id
 * @property string|null $organization_id
 * @property string $purpose
 * @property array<string, mixed> $subject
 * @property string $description_ar
 * @property string $description_en
 * @property string $price_usd
 * @property string $discount_usd
 * @property string $amount_usd
 * @property string $price_currency
 * @property string $exchange_rate
 * @property CarbonImmutable|null $rate_effective_at
 * @property string $amount_gateway
 * @property string $gateway_currency
 * @property string $method
 * @property string $collection
 * @property string $status
 * @property string|null $gateway_reference
 * @property string|null $checkout_url
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable|null $failed_at
 * @property string|null $failure_reason
 * @property string|null $gateway_amount_received
 * @property CarbonImmutable|null $fulfilled_at
 * @property array<string, mixed>|null $fulfillment
 * @property string|null $fulfillment_error
 * @property string $reconciliation_status
 * @property CarbonImmutable|null $reconciled_at
 * @property CarbonImmutable|null $last_gateway_check_at
 * @property string|null $proof_path
 * @property string|null $proof_mime
 * @property int|null $proof_size_bytes
 * @property string|null $proof_hash
 * @property string|null $proof_note
 * @property CarbonImmutable|null $proof_submitted_at
 * @property string|null $review_decision
 * @property string|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $review_note
 * @property CarbonImmutable|null $created_at
 */
final class Payment extends Model
{
    use HasUuids;

    public const STATUS_PENDING = 'pending';

    /** A manual transfer whose receipt the payer uploaded, waiting for staff to confirm it. */
    public const STATUS_UNDER_REVIEW = 'under_review';

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_EXPIRED = 'expired';

    public const STATUSES = [self::STATUS_PENDING, self::STATUS_UNDER_REVIEW, self::STATUS_SUCCEEDED, self::STATUS_FAILED, self::STATUS_CANCELLED, self::STATUS_EXPIRED];

    /** Not yet compared with the gateway. */
    public const RECONCILIATION_UNMATCHED = 'unmatched';

    /** The gateway confirmed the same amount and currency. */
    public const RECONCILIATION_MATCHED = 'matched';

    /** The gateway reported a different amount or currency, or a late success on a closed checkout. */
    public const RECONCILIATION_MISMATCH = 'mismatch';

    public const RECONCILIATION_STATUSES = [self::RECONCILIATION_UNMATCHED, self::RECONCILIATION_MATCHED, self::RECONCILIATION_MISMATCH];

    /** Confirmed by the provider's callback or status query. */
    public const COLLECTION_GATEWAY = 'gateway';

    /** Paid by scanning the administration's QR code, confirmed by staff from the payer's receipt. */
    public const COLLECTION_MANUAL_TRANSFER = 'manual_transfer';

    public const REVIEW_APPROVED = 'approved';

    public const REVIEW_REJECTED = 'rejected';

    /** Private disk and folder of the payers' transfer receipts, served to staff only. */
    public const PROOF_DISK = 'local';

    public const PROOF_DIRECTORY = 'payments/proofs';

    protected $guarded = ['id'];

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isManualTransfer(): bool
    {
        return $this->collection === self::COLLECTION_MANUAL_TRANSFER;
    }

    /** Still open: waiting for the gateway, for the payer's receipt, or for staff to check it. */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_UNDER_REVIEW], true);
    }

    /** @return HasOne<PaymentReceipt, $this> */
    public function receipt(): HasOne
    {
        return $this->hasOne(PaymentReceipt::class);
    }

    /** @return HasMany<PaymentGatewayEvent, $this> */
    public function gatewayEvents(): HasMany
    {
        return $this->hasMany(PaymentGatewayEvent::class);
    }

    protected function casts(): array
    {
        return [
            'subject' => 'array',
            'fulfillment' => 'array',
            'price_usd' => 'decimal:4',
            'discount_usd' => 'decimal:4',
            'amount_usd' => 'decimal:4',
            'exchange_rate' => 'decimal:10',
            'amount_gateway' => 'decimal:2',
            'gateway_amount_received' => 'decimal:2',
            'rate_effective_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
            'fulfilled_at' => 'immutable_datetime',
            'reconciled_at' => 'immutable_datetime',
            'last_gateway_check_at' => 'immutable_datetime',
            'proof_size_bytes' => 'integer',
            'proof_submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
