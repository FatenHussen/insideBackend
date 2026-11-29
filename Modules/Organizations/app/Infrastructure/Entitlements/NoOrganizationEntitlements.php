<?php

namespace Modules\Organizations\Infrastructure\Entitlements;

use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;

/**
 * Default when no package entitlement source is active: nothing is granted.
 * Verification alone never produces a badge (FR-OFC-06).
 */
final class NoOrganizationEntitlements implements OrganizationEntitlements
{
    public function includesVerifiedBadge(string $organizationId): bool
    {
        return false;
    }

    public function includesSearchPriority(string $organizationId): bool
    {
        return false;
    }
}
