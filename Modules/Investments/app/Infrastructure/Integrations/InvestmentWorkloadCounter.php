<?php

namespace Modules\Investments\Infrastructure\Integrations;

use App\Shared\Contracts\StaffWorkloadCounter;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Investments\Infrastructure\Persistence\Models\ReviewTask;

/** FR-NTF-05: projects, progress updates and opportunities waiting for review (D3). */
final class InvestmentWorkloadCounter implements StaffWorkloadCounter
{
    public function countsFor(Authenticatable $staff): array
    {
        if (! (bool) config('inside.features.investments', false) || ! $staff instanceof StaffUser || ! $staff->can('investments.review')) {
            return [];
        }

        return ['investment_reviews_pending' => ReviewTask::query()->where('status', ReviewTask::STATUS_OPEN)->count()];
    }
}
