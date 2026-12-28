<?php

namespace Modules\Payments\Infrastructure\Integrations;

use App\Shared\Contracts\StaffWorkloadCounter;
use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;

/** FR-NTF-05: manual transfer receipts waiting for staff to confirm or reject them (D2). */
final class PaymentWorkloadCounter implements StaffWorkloadCounter
{
    public function countsFor(Authenticatable $staff): array
    {
        if (! (bool) config('inside.features.payments', false) || ! $staff instanceof StaffUser || ! $staff->can('payments.reconcile')) {
            return [];
        }

        return ['payments_under_review' => Payment::query()->where('status', Payment::STATUS_UNDER_REVIEW)->count()];
    }
}
