<?php

namespace Modules\Listings\Domain\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A publisher submitted a revision for review (FR-LST-01 AC-5, FR-LST-05). Moderation opens a review task and runs duplicate detection from it.
 */
final class ListingRevisionSubmitted
{
    use Dispatchable;

    public function __construct(public string $listingId, public string $revisionId, public bool $isEdit) {}
}
