<?php

namespace Modules\Listings\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A listing was archived (sold, rented or its owner's account deleted),
 * whether or not it was public at the time. Archiving is final, so a revision
 * still waiting for review can never be decided (FR-LST-07, FR-AUTH-07).
 */
final class ListingArchived
{
    use Dispatchable;

    public function __construct(public string $listingId, public string $reason) {}
}
