<?php

namespace Modules\Brokerage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiryActivity;

/** One staff-facing timeline entry: what happened, who acted and when. */
final class InquiryActivityResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var BrokerageInquiryActivity $activity */
        $activity = $this->resource;

        return [
            'id' => $activity->id,
            'type' => $activity->type,
            'from_stage' => $activity->from_stage,
            'to_stage' => $activity->to_stage,
            'channel' => $activity->channel,
            'note' => $activity->note,
            'actor_type' => $activity->actor_type,
            'actor_id' => $activity->actor_id,
            'assigned_staff_id' => $activity->assigned_staff_id,
            'occurred_at' => $activity->occurred_at->toISOString(),
        ];
    }
}
