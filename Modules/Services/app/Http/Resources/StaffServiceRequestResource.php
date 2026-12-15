<?php

namespace Modules\Services\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequestNote;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequestStatusChange;

/**
 * Staff view of a service request (FR-ADM-08). The requester's phone is
 * always masked; the full number is released only by the logged reveal.
 *
 * @mixin ServiceRequest
 */
final class StaffServiceRequestResource extends JsonResource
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
            'allowed_transitions' => array_map(fn ($status): string => $status->value, $this->status->allowedTransitions()),
            'service_type' => [
                'id' => $this->serviceType->id,
                'code' => $this->serviceType->code,
                'name_ar' => $this->serviceType->name_ar,
                'name_en' => $this->serviceType->name_en,
            ],
            'requester' => [
                'id' => $this->requester->id,
                'display_name' => $this->requester->display_name,
                'phone_masked' => self::maskPhone($this->requester->phone),
            ],
            'listing_id' => $this->listing_id,
            'region' => ['id' => $this->region->id, 'name_ar' => $this->region->name_ar, 'name_en' => $this->region->name_en],
            'note' => $this->note,
            'preferred_contact_time' => $this->preferred_contact_time,
            'assigned_staff' => $this->assignee === null ? null : [
                'id' => $this->assignee->id,
                'full_name' => $this->assignee->full_name,
            ],
            'assigned_at' => $this->assigned_at?->toISOString(),
            'contacted_at' => $this->contacted_at?->toISOString(),
            'scheduled_at' => $this->scheduled_at?->toISOString(),
            'executed_at' => $this->executed_at?->toISOString(),
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'cancelled_by' => $this->cancelled_by_type,
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'timeline' => $this->whenLoaded('history', fn (): array => $this->history
                ->map(fn (ServiceRequestStatusChange $change): array => [
                    'id' => $change->id,
                    'from_status' => $change->from_status,
                    'to_status' => $change->to_status,
                    'actor_type' => $change->actor_type,
                    'actor_id' => $change->actor_id,
                    'note' => $change->note,
                    'occurred_at' => $change->occurred_at->toISOString(),
                ])->values()->all()),
            'notes' => $this->whenLoaded('notes', fn (): array => $this->notes
                ->map(fn (ServiceRequestNote $note): array => (new ServiceRequestNoteResource($note))->resolve())->values()->all()),
        ];
    }

    private static function maskPhone(string $phone): string
    {
        return substr($phone, 0, 4).str_repeat('*', max(0, strlen($phone) - 6)).substr($phone, -2);
    }
}
