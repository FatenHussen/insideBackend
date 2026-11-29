<?php

namespace Modules\Organizations\Domain\Contracts;

/**
 * FR-OFC-06: the verified badge appears only when the office has been verified
 * AND its current package includes the badge, disappearing again if it moves to
 * a package without it.
 *
 * Verification is owned by Organizations while the package entitlement is owned
 * by Subscriptions. Organizations declares what it needs here and Subscriptions
 * binds the implementation, so the dependency runs in the direction the module
 * registry records (Subscriptions requires Organizations, not the reverse).
 * With no implementation bound, no badge is granted.
 */
interface OrganizationEntitlements
{
    /** Whether a live subscription for this organization includes the badge. */
    public function includesVerifiedBadge(string $organizationId): bool;

    /** Whether a live subscription for this organization includes search priority. */
    public function includesSearchPriority(string $organizationId): bool;
}
