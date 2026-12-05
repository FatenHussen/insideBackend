<?php

namespace Modules\Listings\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A listing left the public scope: archived as sold/rented, or hidden (availability, subscription, moderation). Matching removes it (FR-LST-07 AC-1, FR-REQ-04 AC-2).
 */
final class ListingWithdrawn
{
    use Dispatchable;

    public function __construct(public string $listingId, public string $reason) {}
}
