<?php

namespace Modules\PropertyRequests\Application\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * Record scope for the requests inbox (GAP-018 deny-by-default).
 *
 * - `requests.view_all` sees every request.
 * - Everyone else sees the requests assigned to them, plus, when they may
 *   decide new requests (`requests.accept`, `requests.reject` or
 *   `requests.merge`), the new unassigned requests still waiting for review.
 *   New requests arrive unassigned, so without this the follow-up team could
 *   never accept or reject one (business decision 2026-12-21).
 *
 * Working a request after review (offers, closure, phone reveal) stays limited
 * to its assignee: {@see findAssigned()}. A request outside the scope is
 * reported as not found, so its existence is not disclosed.
 */
final class StaffRequestScope
{
    /** @var list<string> */
    private const REVIEW_PERMISSIONS = ['requests.accept', 'requests.reject', 'requests.merge'];

    public function seesAll(StaffUser $staff): bool
    {
        return $staff->checkPermissionTo('requests.view_all', 'staff');
    }

    /** Whether this staff member may pick up new, unassigned requests for review. */
    public function reviewsUnassigned(StaffUser $staff): bool
    {
        foreach (self::REVIEW_PERMISSIONS as $permission) {
            if ($staff->checkPermissionTo($permission, 'staff')) {
                return true;
            }
        }

        return false;
    }

    /** @return Builder<PropertyRequest> */
    public function visibleTo(StaffUser $staff): Builder
    {
        $query = PropertyRequest::query();
        if ($this->seesAll($staff)) {
            return $query;
        }

        $reviewsUnassigned = $this->reviewsUnassigned($staff);

        return $query->where(function (Builder $scope) use ($staff, $reviewsUnassigned): void {
            $scope->where('assigned_staff_id', $staff->id);
            if ($reviewsUnassigned) {
                $scope->orWhere(function (Builder $unassigned): void {
                    $unassigned->whereNull('assigned_staff_id')->where('status', PropertyRequest::STATUS_PENDING_REVIEW);
                });
            }
        });
    }

    public function find(StaffUser $staff, string $requestId): PropertyRequest
    {
        return $this->visibleTo($staff)->whereKey($requestId)->firstOrFail();
    }

    /** A request the staff member works on after review: assigned to them, or any with view_all. */
    public function findAssigned(StaffUser $staff, string $requestId): PropertyRequest
    {
        $query = PropertyRequest::query()->whereKey($requestId);
        if (! $this->seesAll($staff)) {
            $query->where('assigned_staff_id', $staff->id);
        }

        return $query->firstOrFail();
    }
}
