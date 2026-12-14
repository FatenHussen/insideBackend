<?php

namespace Modules\PropertyRequests\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestMatch;

/**
 * FR-REQ-04 / UC-53 matching between accepted open requests and publicly
 * visible listings.
 *
 * A listing matches when all of these hold:
 * - same purpose and same property type;
 * - location: the request's neighborhood when one was chosen; otherwise the
 *   request's region, where a governorate-level region also covers the
 *   regions inside it;
 * - price in the request's currency (never converted, GAP-011) between
 *   budget_min × (1 − margin) and budget_max × (1 + margin), see
 *   {@see RequestSettings} for the margin;
 * - rooms and area, when the seeker specified them, are minimums: the listing
 *   must have at least that many rooms / square metres.
 *
 * Score (0–100, FR-ADM-02 AC-2 ordering; an engineering default weighting):
 * base 10; location 25 (exact neighborhood or region) or 15 (inside the
 * requested governorate); budget 25 (inside the range) or 10 (inside the
 * margin only); rooms 15 (exact or unspecified) or 8 (more rooms); area 10
 * (within +25% or unspecified) or 5 (larger); furnishing 10 (same or
 * unspecified); floor 5 (same or unspecified).
 *
 * SQL narrows the candidates; {@see score()} is the single authority, so both
 * directions (request → listings and listing → requests) agree.
 */
final class RequestMatching
{
    /** Upper bound of listings scanned when (re)computing one request. */
    private const CANDIDATE_LIMIT = 500;

    /** @var array<string, string|null> */
    private array $regionParents = [];

    public function __construct(private RequestSettings $settings) {}

    /**
     * Recompute the match list of one request. Listings that no longer match
     * are marked removed; a request that is not accepted keeps no active match.
     *
     * @return int Number of active matches.
     */
    public function refreshForRequest(PropertyRequest $request, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        if (! $request->isAccepted()) {
            $this->deactivateForRequest($request, 'request_not_accepted', $now);

            return 0;
        }

        $margin = $this->settings->budgetMarginPercent();
        [$lower, $upper] = $this->budgetBounds($request, $margin);

        $query = Listing::query()->publiclyVisible($now)
            ->where('purpose_id', $request->purpose_id)
            ->where('property_type_id', $request->property_type_id)
            ->where('price_currency', $request->budget_currency)
            ->whereBetween('price_amount', [$lower, $upper]);

        if ($request->neighborhood_id !== null) {
            $query->where('neighborhood_id', $request->neighborhood_id);
        } elseif ($request->region_id !== null) {
            $regionIds = Region::query()->where('parent_id', $request->region_id)->pluck('id')->all();
            $regionIds[] = $request->region_id;
            $query->whereIn('region_id', $regionIds);
        } else {
            $this->deactivateForRequest($request, 'no_location', $now);

            return 0;
        }
        if ($request->rooms !== null) {
            $query->where('rooms', '>=', $request->rooms);
        }
        if ($request->area_sqm !== null) {
            $query->where('area_sqm', '>=', $request->area_sqm);
        }

        $scores = [];
        foreach ($query->orderByDesc('published_at')->orderBy('id')->limit(self::CANDIDATE_LIMIT)->get() as $listing) {
            $score = $this->score($request, $listing, $margin);
            if ($score !== null) {
                $scores[$listing->id] = $score;
            }
        }

        foreach ($scores as $listingId => $score) {
            $this->activate($request->id, $listingId, $score, $now);
        }

        PropertyRequestMatch::query()
            ->where('request_id', $request->id)
            ->whereNull('removed_at')
            ->when($scores !== [], fn ($stale) => $stale->whereNotIn('listing_id', array_keys($scores)))
            ->update(['removed_at' => $now, 'removed_reason' => 'no_longer_matching', 'updated_at' => $now]);

        return count($scores);
    }

    /**
     * React to a listing entering (or changing inside) the public scope:
     * add it to every accepted request it now matches and drop it from those
     * it no longer matches (FR-REQ-04 AC-2).
     *
     * @return int Number of requests the listing currently matches.
     */
    public function matchListing(string $listingId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $listing = Listing::query()->find($listingId);

        if (! $listing instanceof Listing || ! $listing->isPubliclyVisible($now)
            || $listing->purpose_id === null || $listing->property_type_id === null
            || $listing->price_amount === null || $listing->price_currency === null || $listing->region_id === null) {
            $this->removeListing($listingId, 'listing_not_public', $now);

            return 0;
        }

        $margin = $this->settings->budgetMarginPercent();
        $regionScope = array_values(array_filter([$listing->region_id, $this->regionParent($listing->region_id)]));
        $matchedRequestIds = [];

        PropertyRequest::query()->accepted()
            ->where('purpose_id', $listing->purpose_id)
            ->where('property_type_id', $listing->property_type_id)
            ->where('budget_currency', $listing->price_currency)
            ->where(function ($location) use ($listing, $regionScope): void {
                if ($listing->neighborhood_id !== null) {
                    $location->where('neighborhood_id', $listing->neighborhood_id);
                }
                $location->orWhere(fn ($region) => $region->whereNull('neighborhood_id')->whereIn('region_id', $regionScope));
            })
            ->lazyById(200)
            ->each(function (PropertyRequest $request) use ($listing, $margin, $now, &$matchedRequestIds): void {
                $score = $this->score($request, $listing, $margin);
                if ($score !== null) {
                    $this->activate($request->id, $listing->id, $score, $now);
                    $matchedRequestIds[] = $request->id;
                }
            });

        PropertyRequestMatch::query()
            ->where('listing_id', $listing->id)
            ->whereNull('removed_at')
            ->when($matchedRequestIds !== [], fn ($stale) => $stale->whereNotIn('request_id', $matchedRequestIds))
            ->update(['removed_at' => $now, 'removed_reason' => 'no_longer_matching', 'updated_at' => $now]);

        return count($matchedRequestIds);
    }

    /** UC-53 A1: a hidden or archived listing leaves every match list. */
    public function removeListing(string $listingId, string $reason, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        return PropertyRequestMatch::query()
            ->where('listing_id', $listingId)
            ->whereNull('removed_at')
            ->update(['removed_at' => $now, 'removed_reason' => mb_substr($reason, 0, 60), 'updated_at' => $now]);
    }

    public function deactivateForRequest(PropertyRequest $request, string $reason, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        return PropertyRequestMatch::query()
            ->where('request_id', $request->id)
            ->whereNull('removed_at')
            ->update(['removed_at' => $now, 'removed_reason' => $reason, 'updated_at' => $now]);
    }

    /**
     * The authoritative match test and score. Null means "does not match".
     */
    public function score(PropertyRequest $request, Listing $listing, int $marginPercent): ?int
    {
        if ($listing->purpose_id !== $request->purpose_id || $listing->property_type_id !== $request->property_type_id) {
            return null;
        }
        if ($listing->price_amount === null || $listing->price_currency !== $request->budget_currency) {
            return null;
        }

        $price = (string) $listing->price_amount;
        [$lower, $upper] = $this->budgetBounds($request, $marginPercent);
        if (bccomp($price, $lower, 4) < 0 || bccomp($price, $upper, 4) > 0) {
            return null;
        }

        $locationScore = $this->locationScore($request, $listing);
        if ($locationScore === null) {
            return null;
        }
        if ($request->rooms !== null && ($listing->rooms === null || $listing->rooms < $request->rooms)) {
            return null;
        }
        if ($request->area_sqm !== null && ($listing->area_sqm === null || $listing->area_sqm < $request->area_sqm)) {
            return null;
        }

        $insideRange = bccomp($price, (string) $request->budget_min, 4) >= 0 && bccomp($price, (string) $request->budget_max, 4) <= 0;

        $score = 10 + $locationScore + ($insideRange ? 25 : 10);
        $score += match (true) {
            $request->rooms === null, $listing->rooms === $request->rooms => 15,
            default => 8,
        };
        $score += match (true) {
            $request->area_sqm === null, $listing->area_sqm * 4 <= $request->area_sqm * 5 => 10,
            default => 5,
        };
        $score += $request->furnishing === null || $listing->furnishing === $request->furnishing ? 10 : 0;
        $score += $request->floor === null || $listing->floor === $request->floor ? 5 : 0;

        return min(100, $score);
    }

    /**
     * The inclusive price bounds after applying the margin, as exact decimals.
     *
     * @return array{0: numeric-string, 1: numeric-string}
     */
    public function budgetBounds(PropertyRequest $request, int $marginPercent): array
    {
        $lower = bcdiv(bcmul((string) $request->budget_min, (string) (100 - $marginPercent), 4), '100', 4);
        $upper = bcdiv(bcmul((string) $request->budget_max, (string) (100 + $marginPercent), 4), '100', 4);

        return [$lower, $upper];
    }

    private function locationScore(PropertyRequest $request, Listing $listing): ?int
    {
        if ($request->neighborhood_id !== null) {
            return $listing->neighborhood_id === $request->neighborhood_id ? 25 : null;
        }
        if ($request->region_id === null || $listing->region_id === null) {
            return null;
        }
        if ($listing->region_id === $request->region_id) {
            return 25;
        }

        return $this->regionParent($listing->region_id) === $request->region_id ? 15 : null;
    }

    private function regionParent(string $regionId): ?string
    {
        if (! array_key_exists($regionId, $this->regionParents)) {
            $parent = Region::query()->whereKey($regionId)->value('parent_id');
            $this->regionParents[$regionId] = is_string($parent) ? $parent : null;
        }

        return $this->regionParents[$regionId];
    }

    /** Insert a new match or re-activate a removed one, keeping its notification mark. */
    private function activate(string $requestId, string $listingId, int $score, CarbonImmutable $now): void
    {
        $match = PropertyRequestMatch::query()->where('request_id', $requestId)->where('listing_id', $listingId)->first();

        if (! $match instanceof PropertyRequestMatch) {
            try {
                PropertyRequestMatch::query()->create([
                    'request_id' => $requestId,
                    'listing_id' => $listingId,
                    'score' => $score,
                    'matched_at' => $now,
                ]);
            } catch (UniqueConstraintViolationException) {
                // A concurrent publication event inserted the same pair first.
            }

            return;
        }

        if ($match->removed_at !== null || $match->score !== $score) {
            $match->forceFill(['score' => $score, 'removed_at' => null, 'removed_reason' => null])->save();
        }
    }
}
