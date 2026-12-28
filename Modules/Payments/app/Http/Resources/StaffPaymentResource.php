<?php

namespace Modules\Payments\Http\Resources;

use Illuminate\Http\Request;
use Modules\Identity\Http\Resources\StaffCustomerResource;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;

/**
 * A payment in the dashboard (UC-49 step 3): the payer's view plus the payer
 * and office, the gateway reference, the reconciliation state and the
 * outcome of applying the purchase. The payer's number is masked.
 *
 * For a manual transfer, `proof` links the uploaded receipt image with the
 * payer's note, and `review` records who approved or rejected it and why.
 *
 * @mixin Payment
 */
final class StaffPaymentResource extends PaymentResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Payment $payment */
        $payment = $this->resource;
        $payer = User::query()->find($payment->payer_user_id);
        $organization = $payment->organization_id === null ? null : Organization::query()->find($payment->organization_id);

        return [
            ...parent::toArray($request),
            'checkout_url' => $payment->checkout_url,
            'proof' => $payment->proof_submitted_at === null ? null : [
                'image_url' => route('api.v1.admin.payments.proof', ['payment' => $payment->id]),
                'mime_type' => $payment->proof_mime,
                'size_bytes' => $payment->proof_size_bytes,
                'submitted_at' => $payment->proof_submitted_at->toISOString(),
                'note' => $payment->proof_note,
            ],
            'review' => $payment->review_decision === null ? null : [
                'decision' => $payment->review_decision,
                'note' => $payment->review_note,
                'reviewed_by' => $payment->reviewed_by,
                'reviewed_at' => $payment->reviewed_at?->toISOString(),
            ],
            'payer' => $payer === null ? null : [
                'id' => $payer->id,
                'display_name' => $payer->display_name,
                'phone_masked' => StaffCustomerResource::mask($payer->phone),
            ],
            'organization' => $organization === null ? null : ['id' => $organization->id, 'commercial_name' => $organization->commercial_name],
            'gateway_reference' => $payment->gateway_reference,
            'gateway_amount_received' => $payment->gateway_amount_received === null ? null : (string) $payment->gateway_amount_received,
            'failed_at' => $payment->failed_at?->toISOString(),
            'reconciliation_status' => $payment->reconciliation_status,
            'reconciled_at' => $payment->reconciled_at?->toISOString(),
            'last_gateway_check_at' => $payment->last_gateway_check_at?->toISOString(),
            'fulfilled_at' => $payment->fulfilled_at?->toISOString(),
            'fulfillment' => $payment->fulfillment,
            'fulfillment_error' => $payment->fulfillment_error,
        ];
    }

    /** Staff do not pay: the QR block is the payer's. */
    protected function transfer(Payment $payment): ?array
    {
        return null;
    }
}
