<?php

namespace Modules\Listings\Infrastructure\Integrations;

use App\Shared\Contracts\StaffWorkloadCounter;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Listings\Infrastructure\Persistence\Models\ListingContactTask;

/** FR-NTF-05: open owner contact tasks for staff who work them. */
final class ListingWorkloadCounter implements StaffWorkloadCounter
{
    public function countsFor(Authenticatable $staff): array
    {
        if (! $staff instanceof StaffUser || ! $staff->can('listings.follow_up')) {
            return [];
        }

        return ['listing_contact_tasks' => ListingContactTask::query()->where('status', ListingContactTask::STATUS_OPEN)->count()];
    }
}
