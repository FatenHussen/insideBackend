<?php

namespace Modules\Payments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payments\Application\Services\ManualPaymentAccounts;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;

/**
 * A payment as its payer sees it: what was bought, the USD price and the
 * amount in the gateway currency, where to pay while it is pending, and the
 * receipt once paid. Gateway logs and reconciliation stay with staff.
 *
 * A manual transfer (Sham Cash by QR code) carries `transfer` while it is
 * open: the QR code to scan, the exact amount and the payment reference to
 * write in the transfer note. `proof` is the uploaded receipt and the payer's note, and
 * `review` the staff decision (with the reason when it was rejected).
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Payment $payment */
        $payment = $this->resource;
        $receipt = $payment->relationLoaded('receipt') ? $payment->getRelation('receipt') : $payment->receipt()->first();

        return [
            'id' => $payment->id,
            'reference' => $payment->reference,
            'purpose' => $payment->purpose,
            'status' => $payment->status,
            'description' => ['ar' => $payment->description_ar, 'en' => $payment->description_en],
            'subject' => $payment->subject,
            'price' => [
                'price' => (string) $payment->price_usd,
                'discount' => (string) $payment->discount_usd,
                'amount' => (string) $payment->amount_usd,
                'currency' => $payment->price_currency,
            ],
            'gateway_amount' => [
                'amount' => (string) $payment->amount_gateway,
                'currency' => $payment->gateway_currency,
                'rate' => rtrim(rtrim((string) $payment->exchange_rate, '0'), '.'),
                'rate_effective_at' => $payment->rate_effective_at?->toISOString(),
            ],
            'method' => $payment->method,
            'collection' => $payment->collection,
            'checkout_url' => $payment->isPending() ? $payment->checkout_url : null,
            'transfer' => $this->transfer($payment),
            'proof' => $payment->proof_submitted_at === null ? null : [
                'submitted_at' => $payment->proof_submitted_at->toISOString(),
                'note' => $payment->proof_note,
            ],
            'review' => $payment->review_decision === null ? null : [
                'decision' => $payment->review_decision,
                'note' => $payment->review_decision === Payment::REVIEW_REJECTED ? $payment->review_note : null,
                'reviewed_at' => $payment->reviewed_at?->toISOString(),
            ],
            'expires_at' => $payment->expires_at->toISOString(),
            'paid_at' => $payment->paid_at?->toISOString(),
            'failure_reason' => $payment->failure_reason,
            'fulfilled' => $payment->fulfilled_at !== null,
            'receipt' => $receipt === null ? null : (new ReceiptResource($receipt))->resolve($request),
            'created_at' => $payment->created_at?->toISOString(),
        ];
    }

    /**
     * How to pay an open manual transfer: scan the QR code, pay exactly
     * `amount`, and write `reference` (the payment reference) in the transfer
     * note so staff can match the money to the payment.
     *
     * @return array{qr_image_url: string|null, amount: array{amount: string, currency: string}, reference: string, upload_before: string|null}|null
     */
    protected function transfer(Payment $payment): ?array
    {
        if (! $payment->isManualTransfer() || ! $payment->isOpen()) {
            return null;
        }
        $account = app(ManualPaymentAccounts::class)->for($payment->method);

        return [
            'qr_image_url' => self::qrImageUrl($payment->method, $account),
            'amount' => ['amount' => (string) $payment->amount_gateway, 'currency' => $payment->gateway_currency],
            'reference' => $payment->reference,
            'upload_before' => $payment->isPending() ? $payment->expires_at->toISOString() : null,
        ];
    }

    /**
     * The payer's link to the method's QR code; its `v` changes whenever the
     * administration replaces the image, so a cached copy is not reused.
     *
     * @param  array{qr_path: string|null}  $account
     */
    public static function qrImageUrl(string $method, array $account, string $route = 'api.v1.mobile.payments.methods.qr'): ?string
    {
        if ($account['qr_path'] === null) {
            return null;
        }

        return route($route, ['method' => $method, 'v' => substr(sha1($account['qr_path']), 0, 12)]);
    }
}
