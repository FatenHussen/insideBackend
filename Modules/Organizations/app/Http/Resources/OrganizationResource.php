<?php

namespace Modules\Organizations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
            'verified_badge_eligible' => false,
        ];
    }
}
