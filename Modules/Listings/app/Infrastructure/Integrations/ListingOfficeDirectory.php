<?php

namespace Modules\Listings\Infrastructure\Integrations;

use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Subscriptions\Domain\Contracts\OfficeListingDirectory;

/** Listings' answer to the Subscriptions office-listing lookup. */
final class ListingOfficeDirectory implements OfficeListingDirectory
{
    public function publicOfficeListings(string $organizationId, array $listingIds): array
    {
        /** @var array<string, string> $references */
        $references = Listing::query()->publiclyVisible()->whereIn('id', $listingIds)
            ->where('organization_id', $organizationId)->where('publisher_type', Listing::PUBLISHER_OFFICE)
            ->pluck('reference', 'id')->all();

        return $references;
    }

    public function referenceOf(string $listingId): ?string
    {
        $reference = Listing::query()->whereKey($listingId)->value('reference');

        return is_string($reference) ? $reference : null;
    }

    public function titleOf(string $listingId): ?string
    {
        $title = Listing::query()->whereKey($listingId)->value('title_ar');

        return is_string($title) && trim($title) !== '' ? $title : null;
    }
}
