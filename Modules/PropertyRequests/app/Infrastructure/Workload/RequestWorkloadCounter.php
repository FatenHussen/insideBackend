<?php

namespace Modules\PropertyRequests\Infrastructure\Workload;

use App\Shared\Contracts\StaffWorkloadCounter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\PropertyRequests\Application\Services\StaffRequestScope;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * FR-NTF-05 sidebar counters for the requests inbox, under the same record
 * scope as the inbox itself ({@see StaffRequestScope}):
 * - pending review (the team's new-request alert, UC-12 step 9);
 * - assigned requests with seeker responses the employee has not opened;
 * - requests marked "no response" (UC-15 A2).
 */
final class RequestWorkloadCounter implements StaffWorkloadCounter
{
    public function __construct(private StaffRequestScope $scope) {}

    public function countsFor(Authenticatable $staff): array
    {
        if (! $staff instanceof StaffUser
            || ! ($this->scope->seesAll($staff) || $staff->checkPermissionTo('requests.view', 'staff'))) {
            return [];
        }

        return [
            'property_requests_pending_review' => $this->scope->visibleTo($staff)
                ->where('status', PropertyRequest::STATUS_PENDING_REVIEW)->count(),
            'property_requests_new_responses' => PropertyRequest::query()->open()
                ->where('assigned_staff_id', $staff->id)
                ->whereHas('offers', function (Builder $offers): void {
                    $offers->whereNotNull('property_request_offers.responded_at')
                        ->where(function (Builder $unseen): void {
                            $unseen->whereNull('property_requests.responses_acknowledged_at')
                                ->orWhereColumn('property_request_offers.responded_at', '>', 'property_requests.responses_acknowledged_at');
                        });
                })->count(),
            'property_requests_no_response' => $this->scope->visibleTo($staff)->open()
                ->whereNotNull('no_response_flagged_at')->count(),
        ];
    }
}
