<?php

namespace Modules\PropertyRequests\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Http\Resources\StaffCustomerResource;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * A request in the dashboard inbox (FR-ADM-02). The seeker is identified by
 * id, display name and a masked number (NFR-PRV-02), so a seeker without a
 * name is still recognisable; the full number is released solely through the
 * logged reveal action (BR-34, UC-38 A1).
 *
 * @mixin PropertyRequest
 */
final class AdminRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PropertyRequest $model */
        $model = $this->resource;

        return [
            'id' => $model->id,
            'reference' => $model->reference,
            'status' => $model->status,
            'seeker' => [
                'id' => $model->seeker_user_id,
                'display_name' => $model->seeker?->display_name,
                'phone_masked' => $model->seeker === null ? null : StaffCustomerResource::mask($model->seeker->phone),
            ],
            'criteria' => SeekerRequestResource::criteria($model),
            'rejection' => $model->status === PropertyRequest::STATUS_REJECTED ? [
                'reason_code' => $model->rejection_reason_code,
                'note' => $model->rejection_note,
                'rejected_by' => $model->rejected_by,
                'rejected_at' => $model->rejected_at?->toISOString(),
            ] : null,
            'closure' => $model->status === PropertyRequest::STATUS_CLOSED ? [
                'reason' => $model->closure_reason,
                'note' => $model->closure_note,
                'closed_by' => $model->closed_by_type,
                'closed_at' => $model->closed_at?->toISOString(),
                'merged_into_id' => $model->merged_into_id,
                'merged_into_reference' => $model->merged_into_id !== null ? $model->mergedInto?->reference : null,
            ] : null,
            'assigned_staff' => $model->assigned_staff_id === null ? null : [
                'id' => $model->assigned_staff_id,
                'full_name' => $model->assignedStaff?->full_name,
                'assigned_at' => $model->assigned_at?->toISOString(),
            ],
            'accepted_at' => $model->accepted_at?->toISOString(),
            'first_offer_at' => $model->first_offer_at?->toISOString(),
            'first_offer_latency_seconds' => $model->accepted_at !== null && $model->first_offer_at !== null
                ? max(0, (int) $model->accepted_at->diffInSeconds($model->first_offer_at)) : null,
            'last_activity_at' => $model->last_activity_at->toISOString(),
            'continuation_asked_at' => $model->continuation_asked_at?->toISOString(),
            'no_response' => $model->no_response_flagged_at !== null,
            'no_response_flagged_at' => $model->no_response_flagged_at?->toISOString(),
            'seeker_hidden_at' => $model->seeker_hidden_at?->toISOString(),
            'offers_count' => $this->whenCounted('offers'),
            'created_at' => $model->created_at->toISOString(),
            'updated_at' => $model->updated_at->toISOString(),
        ];
    }
}
