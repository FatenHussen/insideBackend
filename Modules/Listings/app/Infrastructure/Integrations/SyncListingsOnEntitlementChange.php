<?php

namespace Modules\Listings\Infrastructure\Integrations;

use App\Shared\Contracts\OrganizationEntitlementParticipant;
use Modules\Listings\Application\Services\ListingVisibility;

/**
 * FR-OFC-05: an office's listings follow its package and verification at
 * once (a new package brings them back up to its limit, an expired one
 * hides them) rather than at the next scheduled lifecycle run.
 */
final class SyncListingsOnEntitlementChange implements OrganizationEntitlementParticipant
{
    public function __construct(private ListingVisibility $visibility) {}

    public function organizationEntitlementChanged(string $organizationId): void
    {
        $this->visibility->syncOrganization($organizationId);
    }
}
