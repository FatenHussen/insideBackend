<?php

namespace Modules\AccessControl\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\AccessControl\Application\PermissionCatalog;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final class StaffAdministration
{
    public function __construct(private SecurityAdministration $security, private AuditRecorder $audit) {}

    /** @param array<string, mixed> $attributes */
    public function create(StaffUser $actor, array $attributes): StaffUser
    {
        return $this->security->run(function () use ($actor, $attributes): StaffUser {
            $actor = $this->security->actor($actor);
            Gate::forUser($actor)->authorize('create', StaffUser::class);

            $staff = new StaffUser;
            $staff->forceFill([
                ...Arr::only($attributes, ['username', 'full_name', 'email']),
                'password' => Hash::make((string) $attributes['password']),
                'status' => 'active',
                'auth_version' => 1,
            ])->save();

            $this->audit->record('staff.created', $actor, StaffUser::class, (string) $staff->id, [], [], $this->snapshot($staff));

            return $staff->load('roles.permissions', 'permissions');
        });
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
            $target->save();

            if ($securityChange) {
                $this->security->revoke($target);
            }

            $this->audit->record('staff.updated', $actor, StaffUser::class, (string) $target->id, [], $before, $this->snapshot($target));

            return $target->load('roles.permissions', 'permissions');
        });
    }

    public function setStatus(StaffUser $actor, StaffUser $target, string $status, string $reason): StaffUser
    {
        return $this->security->run(function () use ($actor, $target, $status, $reason): StaffUser {
            $actor = $this->security->actor($actor);
            $target = StaffUser::query()->findOrFail($target->getKey());
            Gate::forUser($actor)->authorize($status === 'suspended' ? 'suspend' : 'reactivate', $target);

            if ($target->status === $status) {
                return $target->load('roles.permissions', 'permissions');
            }

            if ($status === 'suspended') {
                $this->protectLastAdministrator($target);
            }

            $before = ['status' => $target->status];
            $target->status = $status;
            $target->save();
            $this->security->revoke($target);
            $this->audit->record($status === 'suspended' ? 'staff.suspended' : 'staff.reactivated',
                $actor, StaffUser::class, (string) $target->id, ['reason' => $reason], $before, ['status' => $status]);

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

    /** @return array<string, mixed> */
    private function snapshot(StaffUser $staff): array
    {
        return Arr::only($staff->getAttributes(), ['id', 'username', 'full_name', 'email', 'status']);
    }
}
