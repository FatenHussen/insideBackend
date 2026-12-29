<?php

namespace Modules\Subscriptions\Domain\Contracts;

/**
 * Read access to an office's published listings for package features such as
 * social publication (FR-OFC-08). Implemented by M05 Listings, which already
 * depends on Subscriptions; this contract keeps the dependency one-way.
 */
interface OfficeListingDirectory
{
    /**
     * The publicly visible office listings among the given ids that belong to
     * the organization, keyed by id with their public reference as value.
     *
     * @param  list<string>  $listingIds
     * @return array<string, string>
     */
    public function publicOfficeListings(string $organizationId, array $listingIds): array;

    public function referenceOf(string $listingId): ?string;

    /** The listing's Arabic title as the app shows it, or null when it has none. */
    public function titleOf(string $listingId): ?string;
}
