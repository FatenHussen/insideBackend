<?php

namespace Modules\Listings\Application\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * The "My listings" tabs (draft, pending review, published, rejected, hidden,
 * archived). They fold the three independent listing dimensions (review
 * status, visibility, availability) into one publisher-facing key. The query
 * constraint and the per-listing key share these definitions so the tab
 * counts, the tab contents and each card's badge agree:
 *
 * - archived: archived, whatever the status;
 * - hidden: not archived and hidden for any reason;
 * - draft / pending_review: that status, not archived;
 * - published: published, neither hidden nor archived;
 * - rejected: rejected or returned for changes, not archived.
 *
 * Only "published" excludes hidden listings, so a hidden draft (an office
 * whose package lapsed hides every listing) is listed under both "draft" and
 * "hidden". A listing's own key is archived first; otherwise its review
 * status, with a hidden published listing keyed "hidden", because the next
 * action a publisher can take depends on the review status.
 */
final class ListingDisplayStatus
{
    public const DRAFT = 'draft';

    public const PENDING_REVIEW = 'pending_review';

    public const PUBLISHED = 'published';

    public const REJECTED = 'rejected';

    public const HIDDEN = 'hidden';

    public const ARCHIVED = 'archived';

    /** @var list<string> */
    public const ALL = [self::DRAFT, self::PENDING_REVIEW, self::PUBLISHED, self::REJECTED, self::HIDDEN, self::ARCHIVED];

    public static function of(Listing $listing): string
    {
        if ($listing->archived_at !== null) {
            return self::ARCHIVED;
        }

        return match ($listing->status) {
            Listing::STATUS_PENDING_REVIEW => self::PENDING_REVIEW,
            Listing::STATUS_PUBLISHED => $listing->hidden_at === null ? self::PUBLISHED : self::HIDDEN,
            Listing::STATUS_REJECTED, Listing::STATUS_CHANGES_REQUESTED => self::REJECTED,
            default => self::DRAFT,
        };
    }

    /**
     * @param  Builder<Listing>  $query
     * @return Builder<Listing>
     */
    public static function constrain(Builder $query, string $displayStatus): Builder
    {
        return match ($displayStatus) {
            self::DRAFT => $query->whereNull('archived_at')->where('status', Listing::STATUS_DRAFT),
            self::PENDING_REVIEW => $query->whereNull('archived_at')->where('status', Listing::STATUS_PENDING_REVIEW),
            self::PUBLISHED => $query->whereNull('archived_at')->whereNull('hidden_at')->where('status', Listing::STATUS_PUBLISHED),
            self::REJECTED => $query->whereNull('archived_at')->whereIn('status', [Listing::STATUS_REJECTED, Listing::STATUS_CHANGES_REQUESTED]),
            self::HIDDEN => $query->whereNull('archived_at')->whereNotNull('hidden_at'),
            self::ARCHIVED => $query->whereNotNull('archived_at'),
            default => $query->whereRaw('1 = 0'),
        };
    }
}
