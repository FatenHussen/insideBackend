<?php

namespace Modules\Listings\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * An approved revision became the public content of a listing. Matching and analytics react to it (FR-REQ-04 AC-2).
 */
final class ListingPublished
{
    use Dispatchable;

    public function __construct(public string $listingId, public string $revisionId, public bool $firstPublication) {}
}
