<?php

namespace Modules\PropertyRequests\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestEvent;

/**
 * A timeline entry. The seeker view omits staff identities and receives only
 * entries flagged visible; the dashboard view shows everything, including
 * internal notes (FR-ADM-02 AC-4).
 *
 * @mixin PropertyRequestEvent
 */
final class RequestEventResource extends JsonResource
{
    private bool $forStaff = false;

    public static function forStaff(PropertyRequestEvent $event): self
    {
        $resource = new self($event);
        $resource->forStaff = true;

        return $resource;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PropertyRequestEvent $event */
        $event = $this->resource;

        $data = [
            'id' => $event->id,
            'event_type' => $event->event_type,
            'actor_type' => $event->actor_type,
            'from_status' => $event->from_status,
            'to_status' => $event->to_status,
            'payload' => (object) $this->payload($event),
            'occurred_at' => $event->occurred_at->toISOString(),
        ];

        if ($this->forStaff) {
            $data['actor_id'] = $event->actor_id;
            $data['visible_to_seeker'] = $event->visible_to_seeker;
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function payload(PropertyRequestEvent $event): array
    {
        if ($this->forStaff) {
            return $event->payload;
        }

        return array_intersect_key($event->payload, array_flip([
            'fields', 'reason', 'reason_code', 'note', 'closed_by', 'offer_ids', 'listing_ids', 'offer_id', 'listing_id',
            'response', 'target_reference', 'source_reference',
        ]));
    }
}
