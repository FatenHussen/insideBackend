<?php

namespace Modules\Listings\Infrastructure\Integrations;

use App\Shared\Contracts\CustomerDeletionParticipant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Listings\Domain\Events\ListingArchived;
use Modules\Listings\Domain\Events\ListingWithdrawn;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFavorite;

/**
 * FR-AUTH-07: a deleted account's listings are archived (never deleted, so
 * inquiries and deals keep their references) and its favorites removed.
 */
final class ArchiveListingsOnDeletion implements CustomerDeletionParticipant
{
    public function key(): string
    {
        return 'listings.archive';
    }

    public function handle(string $userId): void
    {
        $now = CarbonImmutable::now();

        [$archived, $withdrawn] = DB::transaction(function () use ($userId, $now): array {
            $listings = Listing::query()->where('owner_user_id', $userId)->whereNull('archived_at')->lockForUpdate()->get();
            $public = [];
            foreach ($listings as $listing) {
                if ($listing->isPubliclyVisible($now)) {
                    $public[] = $listing->id;
                }
                $listing->forceFill([
                    'archived_at' => $now, 'archive_reason' => 'account_deleted',
                    'pending_revision_id' => null, 'featured_from' => null, 'featured_until' => null,
                ])->save();
            }
            ListingFavorite::query()->where('user_id', $userId)->delete();

            return [$listings->modelKeys(), $public];
        });

        foreach ($withdrawn as $listingId) {
            event(new ListingWithdrawn($listingId, 'archived:account_deleted'));
        }
        foreach ($archived as $listingId) {
            event(new ListingArchived($listingId, 'account_deleted'));
        }
    }
}
