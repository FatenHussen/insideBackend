<?php

namespace Modules\Identity\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Modules\Identity\Database\Factories\StaffUserFactory;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property string $id
 * @property string $username
 * @property string $full_name
 * @property string|null $email
 * @property string $password
 * @property string $status active, suspended, or invited (created without a password; cannot sign in until the invitation is accepted)
 * @property string|null $mfa_secret
 * @property array<int, string>|null $recovery_codes
 * @property CarbonImmutable|null $mfa_confirmed_at
 * @property CarbonImmutable|null $mfa_locked_until
 * @property CarbonImmutable|null $last_login_at
 * @property CarbonImmutable|null $password_changed_at
 * @property int|null $last_totp_step
 * @property int $mfa_failed_attempts
 * @property int $auth_version
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Role> $roles
 * @property-read Collection<int, StaffInvitation> $invitations
 */
class StaffUser extends Authenticatable
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<StaffUserFactory> */
    use HasFactory;

    use HasRoles;
    use HasUuids;

    protected string $guard_name = 'staff';

    protected $fillable = ['username', 'full_name', 'email', 'password', 'status'];

    protected $hidden = ['password', 'mfa_secret', 'recovery_codes', 'remember_token'];

    protected $attributes = ['status' => 'active', 'auth_version' => 1, 'mfa_failed_attempts' => 0];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'mfa_secret' => 'encrypted',
            'recovery_codes' => 'array',
            'mfa_confirmed_at' => 'immutable_datetime',
            'mfa_locked_until' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'password_changed_at' => 'immutable_datetime',
            'last_totp_step' => 'integer',
            'mfa_failed_attempts' => 'integer',
            'auth_version' => 'integer',
        ];
    }

    /** @return HasMany<StaffInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(StaffInvitation::class, 'staff_user_id');
    }

    /**
     * The invitation that describes the account now: the accepted one, else
     * the one still open (pending or expired), else the last revoked one.
     * Null for an account created with a password. Resending revokes every
     * open invitation, so at most one is open and the choice never depends on
     * row order.
     */
    public function currentInvitation(): ?StaffInvitation
    {
        $invitations = $this->invitations;

        return $invitations->first(fn (StaffInvitation $invitation): bool => $invitation->accepted_at !== null)
            ?? $invitations->first(fn (StaffInvitation $invitation): bool => $invitation->revoked_at === null)
            ?? $invitations->sortByDesc(fn (StaffInvitation $invitation): int => $invitation->expires_at->getTimestamp())->first();
    }

    protected static function newFactory(): StaffUserFactory
    {
        return StaffUserFactory::new();
    }
}
