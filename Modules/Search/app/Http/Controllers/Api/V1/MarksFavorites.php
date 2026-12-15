<?php

namespace Modules\Search\Http\Controllers\Api\V1;

use Illuminate\Http\Request;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFavorite;

/** The seeker's saved-listing flag on public listing pages, shared by the Search controllers. */
trait MarksFavorites
{
    /**
     * Flags which of these listings the caller has saved, in one query. An
     * unauthenticated caller leaves the flag absent rather than false, so the
     * public payload does not imply a signed-out user has no favorites.
     *
     * @param  list<Listing>  $listings
     */
    protected function markFavorites(Request $request, array $listings): void
    {
        // Public routes carry no auth middleware, so the default guard never
        // reads the bearer token; the Sanctum guard is asked explicitly.
        $user = $request->user('sanctum');

        if (! $user instanceof User || $user->status !== 'active' || $listings === []) {
            return;
        }

        $favorited = ListingFavorite::query()->where('user_id', $user->id)
            ->whereIn('listing_id', array_map(fn (Listing $listing): string => $listing->id, $listings))
            ->pluck('listing_id')->all();

        foreach ($listings as $listing) {
            $listing->setAttribute('is_favorited', in_array($listing->id, $favorited, true));
        }
    }
}
