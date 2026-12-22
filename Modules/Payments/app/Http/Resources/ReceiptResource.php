<?php

namespace Modules\Payments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payments\Infrastructure\Persistence\Models\PaymentReceipt;

/**
 * FR-PAY-04 AC-1: number, date, item, USD price, rate, amount collected and
 * gateway reference. The payer sees it in the app (AC-2); staff see the same.
 *
 * @mixin PaymentReceipt
 */
final class ReceiptResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PaymentReceipt $receipt */
        $receipt = $this->resource;

        return [
            'number' => $receipt->number,
            'issued_at' => $receipt->issued_at->toISOString(),
            'item' => ['ar' => $receipt->item_ar, 'en' => $receipt->item_en],
            'price_usd' => (string) $receipt->price_usd,
            'discount_usd' => (string) $receipt->discount_usd,
            'amount_usd' => (string) $receipt->amount_usd,
            'exchange_rate' => rtrim(rtrim((string) $receipt->exchange_rate, '0'), '.'),
            'amount_collected' => ['amount' => (string) $receipt->amount_collected, 'currency' => $receipt->collected_currency],
            'method' => $receipt->method,
            'gateway_reference' => $receipt->gateway_reference,
        ];
    }
}
