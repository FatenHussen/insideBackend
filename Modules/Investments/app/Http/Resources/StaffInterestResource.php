<?php

namespace Modules\Investments\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Investments\Application\Services\InterestRegistry;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;

/**
 * A registration of interest as INSIDE staff see it (FR-ADM-14). The phone is
 * always masked; the full number is released only by the logged reveal route.
 *
 * @mixin Interest
 */
final class StaffInterestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Interest $interest */
        $interest = $this->resource;
        $seeker = User::query()->find($interest->user_id);

        return [
            'id' => $interest->id,
            'reference' => $interest->reference,
            'opportunity_id' => $interest->opportunity_id,
            'seeker' => $seeker === null ? null : [
                'id' => $seeker->id,
                'display_name' => $seeker->display_name,
                'phone_masked' => InterestRegistry::maskPhone($seeker->phone),
            ],
            'expected_amount' => $interest->expected_amount === null ? null : ['amount' => $interest->expected_amount, 'currency' => $interest->currency],
            'disclaimer_version_id' => $interest->disclaimer_version_id,
            'acknowledged_at' => $interest->acknowledged_at->toISOString(),
            'registered_at' => $interest->created_at?->toISOString(),
        ];
    }
}
