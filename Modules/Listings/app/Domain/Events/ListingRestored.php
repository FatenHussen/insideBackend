<?php

namespace Modules\Listings\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A hidden listing returned to the public scope after its hide reason was cleared.
 */
final class ListingRestored
{
    use Dispatchable;

    public function __construct(public string $listingId) {}
}
