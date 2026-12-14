<?php

namespace Modules\PropertyRequests\Application\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * Record scope for the requests inbox (GAP-018 deny-by-default). A staff member
 * holding `requests.view_all` sees every request; anyone else sees only the
 * requests assigned to them. A request outside the scope is reported as not
 * found, so its existence is not disclosed.
 */
final class StaffRequestScope
{
    public function seesAll(StaffUser $staff): bool
    {
        return $staff->checkPermissionTo('requests.view_all', 'staff');
    }

    /** @return Builder<PropertyRequest> */
    public function visibleTo(StaffUser $staff): Builder
    {
        $query = PropertyRequest::query();

        return $this->seesAll($staff) ? $query : $query->where('assigned_staff_id', $staff->id);
    }

    public function find(StaffUser $staff, string $requestId): PropertyRequest
    {
        return $this->visibleTo($staff)->whereKey($requestId)->firstOrFail();
    }
}
