<?php

namespace Modules\Brokerage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Consent evidence. The accepting user, IP and user agent are operational
 * evidence for the authorized staff consent register (FR-ADM-11) and are
 * omitted from the owner's own view of their consent.
 *
 * The audience is passed in explicitly rather than inferred from whichever
 * guards happen to be authenticated on the request, so a response can never
 * widen because an unrelated session was present.
 */
final class BrokerageConsentResource extends JsonResource
{
    private bool $includesStaffEvidence = false;

    /** Include the staff-only evidence fields in this representation. */
    public function withStaffEvidence(): self
    {
        $this->includesStaffEvidence = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'terms_version_id' => $this->resource->terms_version_id,
            'version_number' => $this->resource->version_number,
            'accepted_body_hash' => $this->resource->accepted_body_hash,
            'accepted_at' => $this->resource->accepted_at->toISOString(),
            'user_id' => $this->when($this->includesStaffEvidence, fn (): string => $this->resource->user_id),
            'accepted_ip' => $this->when($this->includesStaffEvidence, fn (): ?string => $this->resource->accepted_ip),
            'accepted_user_agent' => $this->when($this->includesStaffEvidence, fn (): ?string => $this->resource->accepted_user_agent),
        ];
    }
}
