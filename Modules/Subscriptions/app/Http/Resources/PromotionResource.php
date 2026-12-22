<?php

namespace Modules\Subscriptions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;

/** @mixin SubscriptionPromotion */
final class PromotionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'placement' => $this->placement,
            'source' => $this->source,
            // FR-OFC-09: set only for a promotion the office paid for.
            'payment_id' => $this->payment_id,
            'purchased_by_user_id' => $this->purchased_by_user_id,
            'status' => $this->status(),
            'reason' => $this->reason,
            'starts_at' => $this->starts_at->toISOString(),
            'ends_at' => $this->ends_at->toISOString(),
            'created_by' => $this->created_by,
            'cancelled_at' => $this->cancelled_at?->toISOString(),
            'cancelled_by' => $this->cancelled_by,
            'cancellation_reason' => $this->cancellation_reason,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
