<?php

namespace Modules\Services\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Services\Domain\ServiceRequestStatus;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequestStatusChange;

/**
 * The requester's view of a service request (FR-SRV-02). Staff identity,
 * internal notes and status-change notes are deliberately absent; only the
 * cancellation reason is shared.
 *
 * @mixin ServiceRequest
 */
final class CustomerServiceRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'status_label_ar' => $this->status->labelAr(),
            'status_label_en' => $this->status->labelEn(),
            'is_cancellable' => ! $this->status->isTerminal(),
            'service_type' => [
                'id' => $this->serviceType->id,
                'code' => $this->serviceType->code,
                'name_ar' => $this->serviceType->name_ar,
                'name_en' => $this->serviceType->name_en,
                'price' => $this->serviceType->displayedPrice(),
            ],
            'listing_id' => $this->listing_id,
            // «طلباتي من الخدمات» (Figma 1:6999) names the property the service is for.
            'listing' => $this->listing === null ? null : [
                'id' => $this->listing->id,
                'reference' => $this->listing->reference,
                'title_ar' => $this->listing->title_ar,
                'title_en' => $this->listing->title_en,
            ],
            'region' => ['id' => $this->region->id, 'name_ar' => $this->region->name_ar, 'name_en' => $this->region->name_en],
            'note' => $this->note,
            'preferred_contact_time' => $this->preferred_contact_time,
            'contacted_at' => $this->contacted_at?->toISOString(),
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'cancelled_by' => $this->cancelled_by_type,
            'cancellation_reason' => $this->cancellation_reason,
            'executed_at' => $this->executed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'timeline' => $this->whenLoaded('history', fn (): array => $this->history
                ->map(fn (ServiceRequestStatusChange $change): array => [
                    'from_status' => $change->from_status,
                    'to_status' => $change->to_status,
                    'to_status_label_ar' => ServiceRequestStatus::from($change->to_status)->labelAr(),
                    'to_status_label_en' => ServiceRequestStatus::from($change->to_status)->labelEn(),
                    'occurred_at' => $change->occurred_at->toISOString(),
                ])->values()->all()),
        ];
    }
}
