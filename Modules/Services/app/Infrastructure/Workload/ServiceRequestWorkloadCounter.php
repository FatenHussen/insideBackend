<?php

namespace Modules\Services\Infrastructure\Workload;

use App\Shared\Contracts\StaffWorkloadCounter;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Services\Domain\ServiceRequestStatus;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;

/**
 * FR-NTF-05 AC-1 / UC-16 step 5: the dashboard shows new unassigned service
 * requests to everyone who works the queue, and the open requests assigned to
 * the caller.
 */
final class ServiceRequestWorkloadCounter implements StaffWorkloadCounter
{
    public function countsFor(Authenticatable $staff): array
    {
        if (! $staff instanceof StaffUser) {
            return [];
        }

        if (! $staff->can('service_requests.view') && ! $staff->can('service_requests.view_all')) {
            return [];
        }

        return [
            'service_requests_unassigned' => ServiceRequest::query()
                ->where('status', ServiceRequestStatus::New->value)->whereNull('assigned_staff_id')->count(),
            'service_requests_assigned_open' => ServiceRequest::query()
                ->where('assigned_staff_id', $staff->id)->whereIn('status', ServiceRequestStatus::openValues())->count(),
        ];
    }
}
