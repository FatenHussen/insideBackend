<?php

namespace Modules\Services\Application\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;

/**
 * Record-level scope of the service request queue (FR-ADM-08, GAP-018
 * deny-by-default). `service_requests.view` sees the unassigned pool and the
 * requests assigned to the caller; `service_requests.view_all` sees every
 * request. A request outside the caller's scope is reported as not found.
 */
final class ServiceRequestAccess
{
    public function canViewAll(StaffUser $staff): bool
    {
        return $staff->can('service_requests.view_all');
    }

    /**
     * @param  Builder<ServiceRequest>  $query
     * @return Builder<ServiceRequest>
     */
    public function scopeVisibleTo(Builder $query, StaffUser $staff): Builder
    {
        if ($this->canViewAll($staff)) {
            return $query;
        }

        if (! $staff->can('service_requests.view')) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $scoped) use ($staff): void {
            $scoped->whereNull('assigned_staff_id')->orWhere('assigned_staff_id', $staff->id);
        });
    }

    public function canView(StaffUser $staff, ServiceRequest $request): bool
    {
        if ($this->canViewAll($staff)) {
            return true;
        }

        return $staff->can('service_requests.view')
            && ($request->assigned_staff_id === null || $request->assigned_staff_id === $staff->id);
    }

    /** Only the assignee, or an overseer holding view_all, may change or annotate a request. */
    public function canAct(StaffUser $staff, ServiceRequest $request): bool
    {
        return $this->canViewAll($staff) || $request->assigned_staff_id === $staff->id;
    }

    /** An eligible assignee is an active staff member who can work the queue. */
    public function canBeAssigned(StaffUser $staff): bool
    {
        return $staff->status === 'active'
            && ($staff->can('service_requests.view') || $staff->can('service_requests.view_all'));
    }
}
