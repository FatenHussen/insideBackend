<?php

namespace Modules\AccessControl\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\AccessControl\Application\PermissionCatalog;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\Identity\Application\Services\StaffInvitations;
use Modules\Identity\Infrastructure\Persistence\Models\StaffInvitation;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final class StaffAdministration
{
    public function __construct(private SecurityAdministration $security, private AuditRecorder $audit, private StaffInvitations $invitations) {}

    /**
     * With a password the account is active at once. Without one (UC-48) it
     * is "invited": it gets an unusable random password, cannot sign in, and
     * is emailed an invitation once the transaction has committed.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(StaffUser $actor, array $attributes): StaffUser
    {
        $invited = ($attributes['password'] ?? null) === null;
        $created = $this->security->run(function () use ($actor, $attributes, $invited): array {
            $actor = $this->security->actor($actor);
            Gate::forUser($actor)->authorize('create', StaffUser::class);

            $staff = new StaffUser;
            $staff->forceFill([
                ...Arr::only($attributes, ['username', 'full_name', 'email']),
                'password' => Hash::make($invited ? bin2hex(random_bytes(32)) : (string) $attributes['password']),
                'status' => $invited ? 'invited' : 'active',
                'auth_version' => 1,
            ])->save();

            $this->audit->record('staff.created', $actor, StaffUser::class, (string) $staff->id, [], [], $this->snapshot($staff));
            $issued = $invited ? $this->issueInvitation($actor, $staff, 'staff.invited') : null;

            return ['staff' => $staff, 'issued' => $issued];
        });

        $staff = $created['staff'];
        if ($created['issued'] !== null) {
            $this->invitations->send($staff, $created['issued']['invitation'], $created['issued']['token']);
        }

        return $staff->load('roles.permissions', 'permissions', 'invitations');
    }

    /**
     * UC-48: a new link for a member who has not accepted yet, whether the
     * last one expired, was revoked or never arrived. Every earlier link is
     * revoked.
     */
    public function resendInvitation(StaffUser $actor, StaffUser $target): StaffUser
    {
        $resent = $this->security->run(function () use ($actor, $target): array {
            $actor = $this->security->actor($actor);
            $target = StaffUser::query()->lockForUpdate()->findOrFail($target->getKey());
            Gate::forUser($actor)->authorize('resendInvitation', $target);

            return ['staff' => $target, 'issued' => $this->issueInvitation($actor, $target, 'staff.invitation_resent')];
        });

        $staff = $resent['staff'];
        $this->invitations->send($staff, $resent['issued']['invitation'], $resent['issued']['token']);

        return $staff->load('roles.permissions', 'permissions', 'invitations');
    }

    /** @param array<string, mixed> $attributes */
    public function update(StaffUser $actor, StaffUser $target, array $attributes): StaffUser
    {
        return $this->security->run(function () use ($actor, $target, $attributes): StaffUser {
            $actor = $this->security->actor($actor);
            $target = StaffUser::query()->findOrFail($target->getKey());
            Gate::forUser($actor)->authorize('update', $target);
            $before = $this->snapshot($target);
            $target->forceFill(Arr::only($attributes, ['username', 'full_name', 'email']));
            $securityChange = $target->isDirty(['username', 'email']);
            $emailChange = $target->isDirty('email');

            if ($emailChange && $target->email === null && $target->status === 'invited') {
                throw ValidationException::withMessages(['email' => ['An invited staff member needs an email address to receive the invitation.']]);
            }

            $target->save();

            if ($securityChange) {
                $this->security->revoke($target);
            }

            $this->audit->record('staff.updated', $actor, StaffUser::class, (string) $target->id, [], $before, $this->snapshot($target));

            if ($emailChange) {
                $this->revokeInvitations($actor, $target, 'email_changed');
            }

            return $target->load('roles.permissions', 'permissions');
        });
    }

    public function setStatus(StaffUser $actor, StaffUser $target, string $status, string $reason): StaffUser
    {
        return $this->security->run(function () use ($actor, $target, $status, $reason): StaffUser {
            $actor = $this->security->actor($actor);
            $target = StaffUser::query()->findOrFail($target->getKey());
            Gate::forUser($actor)->authorize($status === 'suspended' ? 'suspend' : 'reactivate', $target);
            $suspending = $status === 'suspended';

            /**
             * UC-48: a member who never accepted an invitation has no usable
             * password, so reactivation returns them to "invited" (ready for
             * a resend) and leaves an invited member as they are.
             */
            if (! $suspending && $this->invitations->awaitsAcceptance($target)) {
                $status = 'invited';
            }

            if ($target->status === $status) {
                return $target->load('roles.permissions', 'permissions');
            }

            if ($suspending) {
                $this->protectLastAdministrator($target);
            }

            $before = ['status' => $target->status];
            $target->status = $status;
            $target->save();
            $this->security->revoke($target);
            $this->audit->record($suspending ? 'staff.suspended' : 'staff.reactivated',
                $actor, StaffUser::class, (string) $target->id, ['reason' => $reason], $before, ['status' => $status]);

            if ($suspending) {
                $this->revokeInvitations($actor, $target, 'suspended');
            }

            return $target->load('roles.permissions', 'permissions');
        });
    }

    /** @param list<string> $roleIds */
    public function assignRoles(StaffUser $actor, StaffUser $target, array $roleIds, string $reason): StaffUser
    {
        return $this->security->run(function () use ($actor, $target, $roleIds, $reason): StaffUser {
            $actor = $this->security->actor($actor);
            $target = StaffUser::query()->findOrFail($target->getKey());
            Gate::forUser($actor)->authorize('assignRoles', $target);
            $roles = Role::query()->where('guard_name', 'staff')->whereIn('id', $roleIds)->with('permissions')->get();

            if ($roles->count() !== count($roleIds)) {
                throw ValidationException::withMessages(['role_ids' => ['Select existing staff roles.']]);
            }

            $actorPermissions = $actor->getAllPermissions()->pluck('name');
            foreach ($roles as $role) {
                abort_unless($role->permissions->pluck('name')->diff($actorPermissions)->isEmpty(), 403);
            }

            if (! $roles->contains('name', 'admin')) {
                $this->protectLastAdministrator($target);
            }

            $before = $target->roles->pluck('id')->all();
            $target->syncRoles($roles);
            $this->security->revoke($target);
            $this->audit->record('staff.roles_assigned', $actor, StaffUser::class, (string) $target->id,
                ['reason' => $reason], ['role_ids' => $before], ['role_ids' => $roles->pluck('id')->all()]);

            return $target->fresh(['roles.permissions', 'permissions']);
        });
    }

    public function revokeSessions(StaffUser $actor, StaffUser $target, string $reason): StaffUser
    {
        return $this->security->run(function () use ($actor, $target, $reason): StaffUser {
            $actor = $this->security->actor($actor);
            $target = StaffUser::query()->findOrFail($target->getKey());
            Gate::forUser($actor)->authorize('revokeSessions', $target);
            $this->security->revoke($target);
            $this->audit->record('staff.sessions_revoked', $actor, StaffUser::class, (string) $target->id, ['reason' => $reason]);

            return $target->load('roles.permissions', 'permissions');
        });
    }

    public function resetMfa(StaffUser $actor, StaffUser $target, string $reason): StaffUser
    {
        return $this->security->run(function () use ($actor, $target, $reason): StaffUser {
            $actor = $this->security->actor($actor);
            $target = StaffUser::query()->findOrFail($target->getKey());
            Gate::forUser($actor)->authorize('resetMfa', $target);
            $this->protectLastAdministrator($target);
            $target->forceFill([
                'mfa_secret' => null, 'mfa_confirmed_at' => null, 'recovery_codes' => null,
                'last_totp_step' => null, 'mfa_failed_attempts' => 0, 'mfa_locked_until' => null,
            ])->save();
            $this->security->revoke($target);
            $this->audit->record('staff.mfa_reset', $actor, StaffUser::class, (string) $target->id, ['reason' => $reason]);

            return $target->load('roles.permissions', 'permissions');
        });
    }

    private function protectLastAdministrator(StaffUser $target): void
    {
        if ($target->status !== 'active' || ! $target->hasRole('admin', 'staff')) {
            return;
        }

        $other = StaffUser::query()->where('status', 'active')->whereKeyNot($target->getKey())
            ->role('admin', 'staff')->get()
            ->contains(fn (StaffUser $staff): bool => $staff->hasAllPermissions(PermissionCatalog::criticalAdministrationPermissions()));

        if (! $other) {
            throw ValidationException::withMessages([
                'staff' => ['The last active administrator cannot lose administrative access.'],
            ]);
        }
    }

    /**
     * Opens a new invitation inside the IAM transaction and audits it; the
     * caller emails it after commit.
     *
     * @return array{invitation: StaffInvitation, token: string}
     */
    private function issueInvitation(StaffUser $actor, StaffUser $staff, string $event): array
    {
        $issued = $this->invitations->issue($staff, $actor);
        $this->audit->record($event, $actor, StaffUser::class, (string) $staff->id, [
            'invitation_id' => $issued['invitation']->id,
            'expires_at' => $issued['invitation']->expires_at->toIso8601String(),
        ]);

        return $issued;
    }

    /** An emailed link must not outlive a suspension or reach an address the account no longer has. */
    private function revokeInvitations(StaffUser $actor, StaffUser $target, string $reason): void
    {
        if ($this->invitations->revokeOpen($target) > 0) {
            $this->audit->record('staff.invitation_revoked', $actor, StaffUser::class, (string) $target->id, ['reason' => $reason]);
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(StaffUser $staff): array
    {
        return Arr::only($staff->getAttributes(), ['id', 'username', 'full_name', 'email', 'status']);
    }
}
