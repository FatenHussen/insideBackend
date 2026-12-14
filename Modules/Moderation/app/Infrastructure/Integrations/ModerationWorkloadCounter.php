<?php

namespace Modules\Moderation\Infrastructure\Integrations;

use App\Shared\Contracts\StaffWorkloadCounter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Moderation\Infrastructure\Persistence\Models\DuplicateCandidate;
use Modules\Moderation\Infrastructure\Persistence\Models\ListingReport;
use Modules\Moderation\Infrastructure\Persistence\Models\ReviewTask;

/** FR-NTF-05: items waiting for review, scoped by the reviewer's grants. */
final class ModerationWorkloadCounter implements StaffWorkloadCounter
{
    public function countsFor(Authenticatable $staff): array
    {
        if (! $staff instanceof StaffUser) {
            return [];
        }
        $counts = [];

        if ($staff->can('listings.review')) {
            $counts['reviews_pending'] = ReviewTask::query()->where('status', ReviewTask::STATUS_OPEN)->count();
            $counts['duplicates_pending'] = DuplicateCandidate::query()->where('status', DuplicateCandidate::STATUS_OPEN)->count();
        }
        if ($staff->can('listing_reports.manage')) {
            $counts['reports_pending'] = ListingReport::query()->where('status', ListingReport::STATUS_OPEN)->count();
        }
        if ($staff->can('organizations.review')) {
            $counts['office_verifications_pending'] = DB::table('organization_verification_requests')->where('status', 'pending')->count();
        }

        return $counts;
    }
}
