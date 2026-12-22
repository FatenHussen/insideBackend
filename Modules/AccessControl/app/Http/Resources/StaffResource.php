<?php

namespace Modules\AccessControl\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/** @mixin StaffUser */
class StaffResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'status' => $this->status,
            'mfa_enabled' => $this->mfa_confirmed_at !== null,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'roles' => $this->roles->map(fn ($role): array => ['id' => $role->id, 'name' => $role->name])->all(),
            'permissions' => $this->getAllPermissions()->pluck('name')->sort()->values()->all(),
            'invitation' => $this->invitation(),
        ];
    }

    /**
     * UC-48 invitation state; null for a member created with a password.
     * sent_at stays null when the email could not be handed to the mailer.
     *
     * @return array{status: string, sent_at: string|null, expires_at: string}|null
     */
    private function invitation(): ?array
    {
        $invitation = $this->currentInvitation();

        return $invitation === null ? null : [
            'status' => $invitation->status(),
            'sent_at' => $invitation->sent_at?->toIso8601String(),
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ];
    }
}
