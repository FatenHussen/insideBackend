<?php

namespace Modules\Payments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payments\Infrastructure\Persistence\Models\AccountTransaction;

/** @mixin AccountTransaction */
final class AccountTransactionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var AccountTransaction $transaction */
        $transaction = $this->resource;

        return [
            'id' => $transaction->id,
            'type' => $transaction->type,
            'payer_user_id' => $transaction->payer_user_id,
            'organization_id' => $transaction->organization_id,
            'payment_id' => $transaction->payment_id,
            'description' => ['ar' => $transaction->description_ar, 'en' => $transaction->description_en],
            'amount_usd' => (string) $transaction->amount_usd,
            'amount_collected' => ['amount' => (string) $transaction->amount_collected, 'currency' => $transaction->collected_currency],
            'occurred_at' => $transaction->occurred_at->toISOString(),
        ];
    }
}
