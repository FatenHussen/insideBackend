<?php

namespace Modules\Payments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;

/**
 * A payment as its payer sees it: what was bought, the USD price and the
 * amount in the gateway currency, where to pay while it is pending, and the
 * receipt once paid. Gateway logs and reconciliation stay with staff.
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
            'checkout_url' => $payment->isPending() ? $payment->checkout_url : null,
            'expires_at' => $payment->expires_at->toISOString(),
            'paid_at' => $payment->paid_at?->toISOString(),
            'failure_reason' => $payment->failure_reason,
            'fulfilled' => $payment->fulfilled_at !== null,
            'receipt' => $receipt === null ? null : (new ReceiptResource($receipt))->resolve($request),
            'created_at' => $payment->created_at?->toISOString(),
        ];
    }
}
