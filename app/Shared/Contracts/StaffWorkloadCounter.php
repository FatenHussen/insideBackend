<?php

namespace App\Shared\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * FR-NTF-05 sidebar counters. Each module that owns a staff work queue
 * registers one implementation under the `inside.staff_workload_counters`
 * container tag; the dashboard aggregates them without knowing their tables.
 */
interface StaffWorkloadCounter
{
    /**
     * Counters visible to this staff member. Implementations must apply the
     * same permission and assignment scope as the queue they count.
     *
     * @return array<string, int> Counter key => pending item count.
     */
    public function countsFor(Authenticatable $staff): array;
}
