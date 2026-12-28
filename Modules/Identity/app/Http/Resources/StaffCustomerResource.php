<?php

namespace Modules\Identity\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Infrastructure\Persistence\Models\User;

/**
 * Customer record as staff see it. The phone number is always masked here;
 * the full number is released only through the separately logged reveal.
 *
 * @mixin User
 */
class StaffCustomerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'display_name' => $this->display_name,
            'email' => $this->email,
            'phone_masked' => self::mask($this->phone),
            'phone_verified' => $this->phone_verified_at !== null,
            'preferred_language' => $this->preferred_language,
            'status' => $this->status,
            'suspended_at' => $this->suspended_at?->toISOString(),
            /** What the customer sees on the suspended screen; the internal reason is in the audit log. */
            'suspension_public_reason' => $this->suspension_user_message,
            'requested_account_types' => $this->requested_account_types,
            'marketing_opt_in' => $this->marketing_opt_in,
            'has_profile_image' => $this->profile_image_path !== null,
            'active_devices' => $this->whenHas('active_devices_count', fn (): int => (int) $this->getAttribute('active_devices_count')),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }

    public static function mask(string $phone): string
    {
        return substr($phone, 0, 4).str_repeat('*', max(0, strlen($phone) - 6)).substr($phone, -2);
    }
}
