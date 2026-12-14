<?php

namespace Modules\Organizations\Infrastructure\Integrations;

use App\Shared\Contracts\StaffWorkloadCounter;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Organizations\Infrastructure\Persistence\Models\CapabilityRequest;

/** FR-NTF-05: developer/investment-company requests waiting for review (D3). */
final class CapabilityWorkloadCounter implements StaffWorkloadCounter
{
    public function countsFor(Authenticatable $staff): array
    {
        if (! (bool) config('inside.features.investments', false) || ! $staff instanceof StaffUser || ! $staff->can('organizations.capabilities.review')) {
            return [];
        }

        return ['capability_requests_pending' => CapabilityRequest::query()->where('status', CapabilityRequest::STATUS_PENDING)->count()];
    }
}
