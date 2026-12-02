<?php

namespace Modules\Organizations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * Office record as staff see it. The commercial registration number stays
 * encrypted and is never serialised; evidence is reached only through the
 * logged document endpoint.
 */
final class StaffOrganizationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Organization $organization */
        $organization = $this->resource;

        return [
            'id' => $organization->id,
            'slug' => $organization->getAttribute('slug'),
            'owner_user_id' => $organization->owner_user_id,
            'commercial_name' => $organization->commercial_name,
            'address' => $organization->getAttribute('address'),
            'contact_numbers' => $organization->getAttribute('contact_numbers'),
            'description' => $organization->getAttribute('description'),
            'has_logo' => $organization->logo_path !== null,
            'verification_status' => $organization->verification_status,
            'account_status' => $organization->account_status,
            'profile_version' => $organization->profile_version,
            'verified_at' => $organization->getAttribute('verified_at')?->toISOString(),
            'created_at' => $organization->getAttribute('created_at')?->toISOString(),
        ];
    }
}
