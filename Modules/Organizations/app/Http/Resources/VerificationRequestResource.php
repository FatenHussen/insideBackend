<?php

namespace Modules\Organizations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Organizations\Infrastructure\Persistence\Models\VerificationRequest;

final class VerificationRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var VerificationRequest $verification */
        $verification = $this->resource;

        return [
            'id' => $verification->id,
            'organization_id' => $verification->organization_id,
            'submission_version' => $verification->submission_version,
            'profile_version' => $verification->profile_version,
            'status' => $verification->status,
            'document_versions' => (object) ($verification->getAttribute('document_versions') ?? []),
            'submitted_at' => $verification->getAttribute('submitted_at')?->toISOString(),
            'decided_at' => $verification->getAttribute('decided_at')?->toISOString(),
        ];
    }
}
