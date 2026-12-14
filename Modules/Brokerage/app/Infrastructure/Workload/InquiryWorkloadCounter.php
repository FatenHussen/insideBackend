<?php

namespace Modules\Brokerage\Infrastructure\Workload;

use App\Shared\Contracts\StaffWorkloadCounter;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * FR-NTF-05 sidebar counters for the inquiry queue, scoped like the queue:
 * the unassigned count only for those who may assign, and the caller's own
 * open assigned inquiries for those who follow inquiries up.
 */
final class InquiryWorkloadCounter implements StaffWorkloadCounter
{
    public function countsFor(Authenticatable $staff): array
    {
        if (! $staff instanceof StaffUser) {
            return [];
        }

        $counts = [];
        if ($staff->can('inquiries.assign')) {
            $counts['inquiries_unassigned'] = BrokerageInquiry::query()
                ->whereNull('assigned_staff_id')
                ->whereNotIn('stage', BrokerageInquiry::TERMINAL_STAGES)
                ->count();
        }
        if ($staff->can('inquiries.view')) {
            $counts['inquiries_assigned_open'] = BrokerageInquiry::query()
                ->where('assigned_staff_id', $staff->id)
                ->whereNotIn('stage', BrokerageInquiry::TERMINAL_STAGES)
                ->count();
        }

        return $counts;
    }
}
