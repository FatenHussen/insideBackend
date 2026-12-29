<?php

namespace App\Shared\Contracts;

/**
 * A module's share of an office gaining, changing or losing its package or
 * its verification (FR-OFC-05): for example, Listings brings the office's
 * listings back as soon as a package starts instead of at the next scheduled
 * run. Implementations are tagged `inside.organization_entitlement_participants`
 * and are called after the change commits, so they read the new state.
 * Handling must be idempotent; the scheduled run stays the safety net.
 */
interface OrganizationEntitlementParticipant
{
    public function organizationEntitlementChanged(string $organizationId): void;
}
