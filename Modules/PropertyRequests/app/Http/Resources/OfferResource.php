<?php

namespace Modules\PropertyRequests\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestOffer;

/**
 * An offer from INSIDE. When its listing has left the public scope the offer
 * is shown as unavailable, without the listing card and without response
 * actions (UC-14 E1). The dashboard view also carries the listing id and the
 * sending employee.
 *
 * @mixin PropertyRequestOffer
 */
final class OfferResource extends JsonResource
{
    private bool $forStaff = false;

    private bool $requestAcceptsResponses = true;

    public static function forSeeker(PropertyRequestOffer $offer, bool $requestAcceptsResponses): self
    {
        $resource = new self($offer);
        $resource->requestAcceptsResponses = $requestAcceptsResponses;

        return $resource;
    }

    public static function forStaff(PropertyRequestOffer $offer): self
    {
        $resource = new self($offer);
        $resource->forStaff = true;

        return $resource;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PropertyRequestOffer $offer */
        $offer = $this->resource;
        $available = $offer->isAvailable();

        $data = [
            'id' => $offer->id,
            'batch_id' => $offer->batch_id,
            'note' => $offer->note,
            'sent_at' => $offer->sent_at->toISOString(),
            'is_available' => $available,
            'can_respond' => $available && $offer->response === null && $this->requestAcceptsResponses && ! $this->forStaff,
            'response' => $offer->response,
            'response_reason' => $offer->response_reason,
            'responded_at' => $offer->responded_at?->toISOString(),
            'listing' => $available && $offer->listing instanceof Listing ? (new MatchedListingResource($offer->listing))->resolve($request) : null,
        ];

        if ($this->forStaff) {
            $data['listing_id'] = $offer->listing_id;
            $data['sent_by'] = $offer->sent_by;
        }

        return $data;
    }
}
