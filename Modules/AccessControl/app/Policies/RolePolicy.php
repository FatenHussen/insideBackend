<?php

namespace Modules\AccessControl\Policies;

use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final class RolePolicy
{
    public function viewAny(StaffUser $actor): bool
    {
        return $actor->hasPermissionTo('roles.view', 'staff');
    }

    public function view(StaffUser $actor, Role $role): bool
    {
        return $role->guard_name === 'staff' && $actor->hasPermissionTo('roles.view', 'staff');
    }

    public function create(StaffUser $actor): bool
    {
        return $actor->hasPermissionTo('roles.manage', 'staff');
    }

    public function update(StaffUser $actor, Role $role): bool
    {
        return $this->canManage($actor, $role);
    }

    public function delete(StaffUser $actor, Role $role): bool
    {
        return $this->canManage($actor, $role);
    }

    public function assignPermissions(StaffUser $actor, Role $role): bool
    {
        return $this->canManage($actor, $role)
            && $actor->hasPermissionTo('permissions.assign', 'staff');
    }

    private function canManage(StaffUser $actor, Role $role): bool
    {
        return $role->guard_name === 'staff'
            && $actor->hasPermissionTo('roles.manage', 'staff')
            && ! $actor->hasRole($role)
            && $role->permissions->pluck('name')->diff($actor->getAllPermissions()->pluck('name'))->isEmpty();
    }
}
