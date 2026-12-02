<?php

namespace Modules\AccessControl\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\AccessControl\Application\PermissionCatalog;
use Modules\AccessControl\Infrastructure\Persistence\Models\Permission;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Spatie\Permission\PermissionRegistrar;

final class RoleAdministration
{
    public function __construct(private SecurityAdministration $security, private AuditRecorder $audit) {}

    /**
     * Creates a role, optionally with its initial permission set, so an
     * administrator defines a role and what it may do in one audited authority
     * change.
     *
     * @param  list<string>  $permissionIds
     */
    public function create(StaffUser $actor, string $name, array $permissionIds = []): Role
    {
        return $this->security->run(function () use ($actor, $name, $permissionIds): Role {
            $actor = $this->security->actor($actor);
            Gate::forUser($actor)->authorize('create', Role::class);
            $this->ensureCustomName($name);
            $role = Role::query()->create(['name' => $name, 'guard_name' => 'staff']);
            $this->audit->record('role.created', $actor, Role::class, (string) $role->id, [], [], ['name' => $name]);

            if ($permissionIds !== []) {
                abort_unless($actor->hasPermissionTo('permissions.assign', 'staff'), 403);
                $permissions = $this->resolvePermissions($actor, $permissionIds);
                $role->syncPermissions($permissions);
                app(PermissionRegistrar::class)->forgetCachedPermissions();
                $this->audit->record('role.permissions_changed', $actor, Role::class, (string) $role->id,
                    ['reason' => 'Initial permission set at role creation.'],
                    ['permission_ids' => []], ['permission_ids' => $permissionIds]);
            }

            return $role->load('permissions');
        });
    }

    public function rename(StaffUser $actor, Role $role, string $name): Role
    {
        return $this->security->run(function () use ($actor, $role, $name): Role {
            $actor = $this->security->actor($actor);
            $role = Role::query()->findOrFail($role->getKey());
            Gate::forUser($actor)->authorize('update', $role);
            $this->ensureCustomName($role->name);
            $this->ensureCustomName($name);
            $before = ['name' => $role->name];
            $role->name = $name;
            $role->save();
            $this->revokeRoleSessions($role);
            $this->audit->record('role.updated', $actor, Role::class, (string) $role->id, [], $before, ['name' => $name]);

            return $role->load('permissions');
        });
    }

    public function delete(StaffUser $actor, Role $role, string $reason): void
    {
        $this->security->run(function () use ($actor, $role, $reason): void {
            $actor = $this->security->actor($actor);
            $role = Role::query()->findOrFail($role->getKey());
            Gate::forUser($actor)->authorize('delete', $role);
            $this->ensureCustomName($role->name);

            if ($role->users()->exists()) {
                throw ValidationException::withMessages(['role' => ['Remove staff assignments before deleting this role.']]);
            }

            $id = (string) $role->id;
            $before = ['name' => $role->name, 'permissions' => $role->permissions->pluck('name')->all()];
            $role->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $this->audit->record('role.deleted', $actor, Role::class, $id, ['reason' => $reason], $before);
        });
    }

    /** @param list<string> $permissionIds */
    public function assignPermissions(StaffUser $actor, Role $role, array $permissionIds, string $reason): Role
    {
        return $this->security->run(function () use ($actor, $role, $permissionIds, $reason): Role {
            $actor = $this->security->actor($actor);
            $role = Role::query()->findOrFail($role->getKey());
            Gate::forUser($actor)->authorize('assignPermissions', $role);

            if ($role->name === 'admin') {
                throw ValidationException::withMessages(['role' => ['The bootstrap administrator role is a protected recovery anchor.']]);
            }

            $permissions = $this->resolvePermissions($actor, $permissionIds);
            $before = $role->permissions->pluck('id')->all();
            $role->syncPermissions($permissions);
            $this->revokeRoleSessions($role);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            $this->audit->record('role.permissions_changed', $actor, Role::class, (string) $role->id,
                ['reason' => $reason], ['permission_ids' => $before], ['permission_ids' => $permissionIds]);

            return $role->load('permissions');
        });
    }

    /**
     * Restricts a requested set to the active catalog and refuses any
     * permission the actor does not itself hold, so no caller grants authority
     * beyond their own.
     *
     * @param  list<string>  $permissionIds
     * @return Collection<int, Permission>
     */
    private function resolvePermissions(StaffUser $actor, array $permissionIds): Collection
    {
        $permissions = Permission::query()->where('guard_name', 'staff')->whereIn('id', $permissionIds)
            ->whereIn('name', array_keys(PermissionCatalog::active()))->get();

        if ($permissions->count() !== count($permissionIds)) {
            throw ValidationException::withMessages(['permission_ids' => ['Select active staff permissions.']]);
        }

        abort_unless($permissions->pluck('name')->diff($actor->getAllPermissions()->pluck('name'))->isEmpty(), 403);

        return $permissions;
    }

    private function ensureCustomName(string $name): void
    {
        if (in_array($name, PermissionCatalog::builtInRoles(), true)) {
            throw ValidationException::withMessages(['name' => ['Built-in role names are reserved and cannot be renamed or deleted.']]);
        }
    }

    private function revokeRoleSessions(Role $role): void
    {
        StaffUser::query()->whereHas('roles', fn ($query) => $query->where('roles.id', $role->id))
            ->each(fn (StaffUser $staff) => $this->security->revoke($staff));
    }
}
