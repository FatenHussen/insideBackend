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

    public function summaries(array $listingIds): array
    {
        if ($listingIds === []) {
            return [];
        }

        return Listing::query()->whereIn('id', $listingIds)->get(['id', 'reference', 'title_ar', 'title_en'])
            ->mapWithKeys(fn (Listing $listing): array => [$listing->id => [
                'id' => $listing->id, 'reference' => $listing->reference, 'title_ar' => $listing->title_ar, 'title_en' => $listing->title_en,
            ]])->all();
    }

    public function ownedOfficeListingIds(string $organizationId, array $listingIds): array
    {
        if ($listingIds === []) {
            return [];
        }

        /** @var list<string> $ids */
        $ids = Listing::query()->whereIn('id', $listingIds)->where('organization_id', $organizationId)
            ->where('publisher_type', Listing::PUBLISHER_OFFICE)->whereNull('archived_at')->pluck('id')->values()->all();

        return $ids;
    }

    public function titleOf(string $listingId): ?string
    {
        $title = Listing::query()->whereKey($listingId)->value('title_ar');

        return is_string($title) && trim($title) !== '' ? $title : null;
    }
}
