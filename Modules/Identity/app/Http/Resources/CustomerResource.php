<?php

namespace Modules\Identity\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Infrastructure\Integrations\RegionDirectory;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/** @mixin User */
class CustomerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'display_name' => $this->display_name, 'email' => $this->email,
            'phone_masked' => substr($this->phone, 0, 4).str_repeat('*', max(0, strlen($this->phone) - 6)).substr($this->phone, -2),
            'phone_verified' => $this->phone_verified_at !== null,
            'preferred_language' => $this->preferred_language, 'status' => $this->status,
            'requested_account_types' => $this->requested_account_types,
            'individual_capabilities' => ['seeker', 'owner'], 'organization_verified' => false,
            'marketing_opt_in' => $this->marketing_opt_in, 'has_profile_image' => $this->profile_image_path !== null,
            'created_at' => $this->created_at?->toISOString(),
            /** Onboarding is complete once the customer has given a name after verifying the phone. */
            'profile_completed' => is_string($this->display_name) && $this->display_name !== '',
            'home_region' => app(RegionDirectory::class)->summary($this->home_region_id),
        ];
    }
}
