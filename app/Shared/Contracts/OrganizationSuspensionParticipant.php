<?php

namespace App\Shared\Contracts;

/**
 * A module's share of suspending or reactivating an office (FR-ADM-01): for
 * example, Listings hides the office's listings at once instead of at the
 * next scheduled run. Implementations are tagged
 * `inside.organization_suspension_participants` and are called inside the
 * transaction that changes the office's account status. Handling must be
 * idempotent.
 */
interface OrganizationSuspensionParticipant
{
    public function organizationSuspended(string $organizationId): void;

    public function organizationReactivated(string $organizationId): void;
}
