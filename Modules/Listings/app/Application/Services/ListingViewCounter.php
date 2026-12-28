<?php

namespace Modules\Listings\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * Counts a public listing view once per viewer per day (Figma 1:10171,
 * 1:13317). A signed-in customer is one viewer on every device; a guest is
 * told apart by address and browser. The publisher's own visits do not
 * count. Only a keyed hash of the viewer is stored, never the address.
 */
final class ListingViewCounter
{
    /** Day rows older than this many days are pruned; only today's matter. */
    public const RETENTION_DAYS = 2;

    /** Records the view and reports whether it was counted. */
    public function record(Listing $listing, Request $request): bool
    {
        $viewer = $request->user('sanctum');
        if ($viewer instanceof User && $viewer->id === $listing->owner_user_id) {
            return false;
        }

        $identity = $viewer instanceof User
            ? 'user:'.$viewer->id
            : 'guest:'.($request->ip() ?? 'unknown').'|'.mb_substr((string) $request->userAgent(), 0, 255);
        $now = CarbonImmutable::now();

        $counted = DB::table('listing_view_days')->insertOrIgnore([
            'listing_id' => $listing->id,
            'viewer_hash' => hash_hmac('sha256', $identity, (string) config('app.key')),
            'viewed_on' => $now->toDateString(),
            'created_at' => $now,
        ]) === 1;

        if ($counted) {
            // Not through the model, so a view never touches updated_at.
            DB::table('listings')->where('id', $listing->id)->increment('views_count');
            $listing->views_count = (int) $listing->views_count + 1;
        }

        return $counted;
    }

    /** Drops day rows that can no longer dedupe a view. */
    public function prune(): int
    {
        return DB::table('listing_view_days')
            ->where('viewed_on', '<', CarbonImmutable::now()->subDays(self::RETENTION_DAYS)->toDateString())
            ->delete();
    }
}
