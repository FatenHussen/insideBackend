<?php

namespace Modules\Listings\Infrastructure\Integrations;

use App\Shared\Contracts\CustomerSuspensionParticipant;
use App\Shared\Contracts\OrganizationSuspensionParticipant;
use Modules\Listings\Application\Services\ListingVisibility;

/**
 * A suspended customer's own listings, and a suspended office's listings, are
 * hidden at once and come back on reactivation unless another reason keeps
 * them hidden. Office listings follow the office, not its owner's account.
 */
final class HideListingsOnSuspension implements CustomerSuspensionParticipant, OrganizationSuspensionParticipant
{
    public function __construct(private ListingVisibility $visibility) {}

    public function customerSuspended(string $userId): void
    {
        $this->visibility->syncOwnerAccount($userId, suspended: true);
    }

    public function customerReactivated(string $userId): void
    {
        $this->visibility->syncOwnerAccount($userId, suspended: false);
    }

    public function organizationSuspended(string $organizationId): void
    {
        $this->visibility->syncOfficeSuspension($organizationId, suspended: true);
    }

    public function organizationReactivated(string $organizationId): void
    {
        $this->visibility->syncOfficeSuspension($organizationId, suspended: false);
    }
}
