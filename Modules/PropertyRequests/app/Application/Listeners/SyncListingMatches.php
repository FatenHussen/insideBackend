<?php

namespace Modules\PropertyRequests\Application\Listeners;

use Modules\Listings\Domain\Events\ListingPublished;
use Modules\Listings\Domain\Events\ListingRestored;
use Modules\Listings\Domain\Events\ListingWithdrawn;
use Modules\PropertyRequests\Application\Services\RequestMatching;

/**
 * FR-REQ-04 AC-2 / UC-53: keeps match lists in step with the public listing
 * scope. Every handler is idempotent, so a replayed event changes nothing.
 */
final class SyncListingMatches
{
    public function __construct(private RequestMatching $matching) {}

    public function published(ListingPublished $event): void
    {
        $this->matching->matchListing($event->listingId);
    }

    public function restored(ListingRestored $event): void
    {
        $this->matching->matchListing($event->listingId);
    }

    public function withdrawn(ListingWithdrawn $event): void
    {
        $this->matching->removeListing($event->listingId, $event->reason);
    }
}
