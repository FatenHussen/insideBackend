<?php

namespace Modules\Investments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;

/**
 * The seeker's own registration (UC-34 ر1: shown again with the amount
 * editable), with its number («رقم التسجيل INT-0387») and the opportunity
 * title for the confirmation screen.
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
        $opportunity = Opportunity::query()->withTrashed()->find($interest->opportunity_id);

        return [
            'id' => $interest->id,
            'reference' => $interest->reference,
            'opportunity_id' => $interest->opportunity_id,
            'opportunity' => $opportunity === null ? null : ['id' => $opportunity->id, 'reference' => $opportunity->reference, 'title' => $opportunity->title],
            'expected_amount' => $interest->expected_amount === null ? null : ['amount' => $interest->expected_amount, 'currency' => $interest->currency],
            'disclaimer_version_id' => $interest->disclaimer_version_id,
            'acknowledged_at' => $interest->acknowledged_at->toISOString(),
            'registered_at' => $interest->created_at?->toISOString(),
        ];
    }
}
