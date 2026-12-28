<?php

namespace Modules\Organizations\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Infrastructure\Integrations\RegionDirectory;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * Office record as staff see it. The commercial registration number stays
 * encrypted and is never serialised; evidence is reached only through the
 * logged document endpoint. The logo and cover URLs point at the staff image
 * routes, which need the staff bearer token, so the dashboard loads them as blobs.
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
            'logo_url' => $organization->logo_path !== null ? route('api.v1.admin.organizations.logo', $organization->id) : null,
            'verification_status' => $organization->verification_status,
            'account_status' => $organization->account_status,
            'profile_version' => $organization->profile_version,
            'verified_at' => $organization->getAttribute('verified_at')?->toISOString(),
            'suspended_at' => $organization->getAttribute('suspended_at')?->toISOString(),
            /** What the office sees; the internal reason is in the audit log. */
            'suspension_public_reason' => $organization->getAttribute('suspension_reason'),
            'created_at' => $organization->getAttribute('created_at')?->toISOString(),
            'region' => app(RegionDirectory::class)->summary($organization->region_id),
            'whatsapp_number' => $organization->whatsapp_number,
            'has_cover' => $organization->cover_path !== null,
            'cover_url' => $organization->cover_path !== null ? route('api.v1.admin.organizations.cover', $organization->id) : null,
            /** Onboarding may leave the number out; such an office cannot be submitted for verification yet. */
            'has_commercial_registration_number' => $organization->commercial_registration_hash !== null,
        ];
    }
}
