<?php

namespace Modules\PropertyRequests\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestMatch;

/**
 * A matching property (FR-REQ-04). The seeker sees whether it is new to them;
 * the dashboard sees the score used for ordering (FR-ADM-02 AC-2) and whether
 * it was already sent as an offer.
 *
 * @mixin PropertyRequestMatch
 */
final class MatchResource extends JsonResource
{
    private bool $forStaff = false;

    public static function forStaff(PropertyRequestMatch $match): self
    {
        $resource = new self($match);
        $resource->forStaff = true;

        return $resource;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PropertyRequestMatch $match */
        $match = $this->resource;

        $data = [
            'id' => $match->id,
            'matched_at' => $match->matched_at->toISOString(),
            'listing' => $match->listing instanceof Listing ? (new MatchedListingResource($match->listing))->resolve($request) : null,
        ];

        if ($this->forStaff) {
            $data['score'] = $match->score;
            $data['already_offered'] = (bool) $match->getAttribute('already_offered');
        } else {
            $data['is_new'] = $match->seen_at === null;
        }

        return $data;
    }
}
