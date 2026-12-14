<?php

namespace Modules\Organizations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityRequest;

/**
 * A capability submission and its outcome. The deciding reviewer's identity
 * stays internal; the reason is returned so the owner knows what to correct.
 *
 * @mixin CapabilityRequest
 */
final class CapabilityRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var CapabilityRequest $capabilityRequest */
        $capabilityRequest = $this->resource;

        return [
            'id' => $capabilityRequest->id,
            'organization_id' => $capabilityRequest->organization_id,
            'capability_type' => $capabilityRequest->capability_type,
            'submission_version' => $capabilityRequest->submission_version,
            'status' => $capabilityRequest->status,
            'submitted_at' => $capabilityRequest->submitted_at->toISOString(),
            'decided_at' => $capabilityRequest->decided_at?->toISOString(),
            'decision_reason' => $capabilityRequest->decision_reason,
        ];
    }
}
