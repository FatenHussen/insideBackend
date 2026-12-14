<?php

namespace Modules\Investments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;

/**
 * The seeker's own registration (UC-34 ر1: shown again with the amount editable).
 *
 * @mixin Interest
 */
final class SeekerInterestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Interest $interest */
        $interest = $this->resource;

        return [
            'id' => $interest->id,
            'opportunity_id' => $interest->opportunity_id,
            'expected_amount' => $interest->expected_amount === null ? null : ['amount' => $interest->expected_amount, 'currency' => $interest->currency],
            'disclaimer_version_id' => $interest->disclaimer_version_id,
            'acknowledged_at' => $interest->acknowledged_at->toISOString(),
            'registered_at' => $interest->created_at?->toISOString(),
        ];
    }
}
