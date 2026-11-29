<?php

namespace Modules\Organizations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;

final class OrganizationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id, 'slug' => $this->resource->slug,
            'commercial_name' => $this->resource->commercial_name,
            'logo_url' => $this->resource->logo_path ? route('api.v1.public.organizations.logo', $this->resource->id) : null,
            'address' => $this->resource->address, 'contact_numbers' => $this->resource->contact_numbers,
            'description' => $this->resource->description,
            'verification_status' => $this->resource->verification_status,
            'account_status' => $this->resource->account_status,
            /**
             * FR-OFC-06: verification alone is not enough — the current package
             * must include the badge, and it disappears if the office moves to
             * a package without it or its subscription lapses.
             */
            'verified_badge_eligible' => $this->resource->verification_status === 'verified'
                && app(OrganizationEntitlements::class)->includesVerifiedBadge((string) $this->resource->id),
        ];
    }
}
