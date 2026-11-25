<?php

namespace Modules\AccessControl\Policies;

use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final class StaffPolicy
{
    public function viewAny(StaffUser $actor): bool
    {
        return $actor->hasPermissionTo('staff.view', 'staff');
    }

    public function view(StaffUser $actor, StaffUser $target): bool
    {
        return $actor->hasPermissionTo('staff.view', 'staff');
    }

    public function create(StaffUser $actor): bool
    {
        return $actor->hasPermissionTo('staff.create', 'staff');
    }

    public function update(StaffUser $actor, StaffUser $target): bool
    {
        return $this->canManage($actor, $target, 'staff.update');
    }

    public function suspend(StaffUser $actor, StaffUser $target): bool
    {
        return ! $actor->is($target) && $this->canManage($actor, $target, 'staff.suspend');
    }

    public function reactivate(StaffUser $actor, StaffUser $target): bool
    {
        return ! $actor->is($target) && $this->canManage($actor, $target, 'staff.reactivate');
    }

    public function assignRoles(StaffUser $actor, StaffUser $target): bool
    {
        return ! $actor->is($target) && $this->canManage($actor, $target, 'staff.roles.assign');
    }

    public function revokeSessions(StaffUser $actor, StaffUser $target): bool
    {
        return ! $actor->is($target) && $this->canManage($actor, $target, 'staff.sessions.revoke');
    }

    public function resetMfa(StaffUser $actor, StaffUser $target): bool
    {
        return ! $actor->is($target) && $this->canManage($actor, $target, 'staff.mfa.reset');
    }

    private function canManage(StaffUser $actor, StaffUser $target, string $permission): bool
    {
        if (! $actor->hasPermissionTo($permission, 'staff')) {
            return false;
        }

        return $target->getAllPermissions()->pluck('name')
            ->diff($actor->getAllPermissions()->pluck('name'))->isEmpty();
    }
}
