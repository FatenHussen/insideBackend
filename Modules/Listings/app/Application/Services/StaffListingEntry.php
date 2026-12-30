<?php

namespace Modules\Listings\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Domain\Exceptions\ListingException;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * Dashboard «إضافة عقار»: the team enters a listing for an existing owner or
 * office and publishes it at once, without the review queue. The listing
 * belongs to its owner or office exactly as if published from the app, so the
 * same completeness, quota, office and brokerage terms rules apply; the
 * wizard runs as the publisher, and every staff step is audited.
 */
final class StaffListingEntry
{
    public function __construct(
        private ListingPublishing $publishing,
        private ListingReviewOutcomes $outcomes,
        private AuditRecorder $audit,
    ) {}

    /** Opens the draft for the chosen owner account or office. */
    public function create(StaffUser $staff, string $publisherType, ?string $ownerUserId, ?string $organizationId, string $propertyTypeId, string $purposeId): Listing
    {
        $listing = DB::transaction(function () use ($staff, $publisherType, $ownerUserId, $organizationId, $propertyTypeId, $purposeId): Listing {
            $publisher = $publisherType === Listing::PUBLISHER_OFFICE
                ? $this->officeOwner((string) $organizationId)
                : User::query()->whereKey($ownerUserId)->where('status', 'active')->firstOrFail();

            $listing = $this->publishing->createDraft($publisher, $publisherType, $propertyTypeId, $purposeId);
            if ($publisherType === Listing::PUBLISHER_OFFICE && $listing->organization_id !== $organizationId) {
                throw ListingException::officeNotEntitled('no_office');
            }
            $listing->forceFill(['created_by_staff_id' => $staff->id])->save();

            return $listing;
        });

        $this->audit->record('listing.created_by_staff', $staff, 'listing', $listing->id, [
            'publisher_type' => $listing->publisher_type,
            'owner_user_id' => $listing->owner_user_id,
            'organization_id' => $listing->organization_id,
        ]);

        return $listing;
    }

    /**
     * The account the wizard runs as: the listing's owner, who is also the
     * office owner for an office listing.
     */
    public function publisherOf(Listing $listing): User
    {
        return User::query()->findOrFail($listing->owner_user_id);
    }

    /**
     * Freezes the draft and approves it in one transaction, so the listing is
     * either published or left as a draft. `note` is what the team confirmed
     * with the publisher (for an owner: acceptance of the brokerage terms).
     */
    public function publish(Listing $listing, StaffUser $staff, string $note): Listing
    {
        $now = CarbonImmutable::now();

        $published = DB::transaction(function () use ($listing, $staff, $now): Listing {
            $revision = $this->publishing->submitForStaff($listing, $staff, $now);

            return $this->outcomes->approve($revision->id, $staff->id, $now);
        });

        $this->audit->record('listing.published_by_staff', $staff, 'listing', $listing->id, [
            'revision_id' => $published->approved_revision_id,
            'publisher_type' => $published->publisher_type,
            'note' => $note,
        ]);

        return $published;
    }

    private function officeOwner(string $organizationId): User
    {
        $organization = Organization::query()->findOrFail($organizationId);

        return User::query()->findOrFail($organization->owner_user_id);
    }
}
