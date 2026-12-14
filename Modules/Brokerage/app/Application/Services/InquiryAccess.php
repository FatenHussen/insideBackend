<?php

namespace Modules\Brokerage\Application\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * Record-level scope for the inquiry queue (FR-ADM-03, BR-34).
 *
 * `inquiries.view_all` sees and acts on every inquiry. Anyone else sees only
 * inquiries assigned to them, plus the unassigned queue when they may assign.
 * Acting on an inquiry (stage, deal, commission, reveal) always needs the
 * assignment or `inquiries.view_all`. A record outside scope is reported as
 * not found so its existence is not disclosed.
 */
final class InquiryAccess
{
    public function canViewAll(StaffUser $staff): bool
    {
        return $staff->can('inquiries.view_all');
    }

    /** @return Builder<BrokerageInquiry> */
    public function visibleQuery(StaffUser $staff): Builder
    {
        $query = BrokerageInquiry::query();
        if ($this->canViewAll($staff)) {
            return $query;
        }

        $canAssign = $staff->can('inquiries.assign');

        return $query->where(function (Builder $scope) use ($staff, $canAssign): void {
            $scope->where('assigned_staff_id', $staff->id);
            if ($canAssign) {
                $scope->orWhereNull('assigned_staff_id');
            }
        });
    }

    public function findVisible(StaffUser $staff, string $inquiryId): BrokerageInquiry
    {
        return $this->visibleQuery($staff)->whereKey($inquiryId)->firstOrFail();
    }

    public function findActionable(StaffUser $staff, string $inquiryId): BrokerageInquiry
    {
        $query = BrokerageInquiry::query()->whereKey($inquiryId);
        if (! $this->canViewAll($staff)) {
            $query->where('assigned_staff_id', $staff->id);
        }

        return $query->firstOrFail();
    }
}
