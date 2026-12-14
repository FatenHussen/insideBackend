<?php

namespace Modules\Brokerage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * The seeker's own view of an inquiry. It never carries internal notes, the
 * timeline, deal or commission data, staff identifiers or anything about the
 * listing owner (BR-03, FR-SRCH-06 AC-4); the handling employee appears by
 * display name only.
 */
final class SeekerInquiryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var BrokerageInquiry $inquiry */
        $inquiry = $this->resource;
        $handler = $inquiry->relationLoaded('assignedStaff') ? $inquiry->assignedStaff : null;

        return [
            'id' => $inquiry->id,
            'listing_id' => $inquiry->listing_id,
            'listing_reference' => $inquiry->listing_reference,
            'channel' => $inquiry->channel,
            'stage' => $inquiry->stage,
            'is_open' => ! $inquiry->isTerminal(),
            'contact_count' => $inquiry->contact_count,
            'handled_by' => $handler instanceof StaffUser ? $handler->full_name : null,
            'last_contacted_at' => $inquiry->last_contacted_at->toISOString(),
            'closed_at' => $inquiry->closed_at?->toISOString(),
            'created_at' => $inquiry->created_at->toISOString(),
        ];
    }
}
