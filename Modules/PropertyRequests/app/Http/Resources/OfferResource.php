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
 * sending employee's id; both views show that employee's first name.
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
            'response_reason_code' => $offer->response_reason_code,
            'response_reason' => $offer->response_reason,
            'responded_at' => $offer->responded_at?->toISOString(),
            'sender' => self::sender($offer),
            'listing' => $available && $offer->listing instanceof Listing ? (new MatchedListingResource($offer->listing))->resolve($request) : null,
        ];

        if ($this->forStaff) {
            $data['listing_id'] = $offer->listing_id;
            $data['sent_by'] = $offer->sent_by;
        }

        return $data;
    }

    /**
     * "ملاحظة سارة من فريق Inside": the seeker sees only the first name of the
     * employee who sent the offer, never their full name or id.
     *
     * @return array{first_name: string}|null
     */
    private static function sender(PropertyRequestOffer $offer): ?array
    {
        $words = preg_split('/\s+/u', trim((string) $offer->sender?->full_name), 2);
        $firstName = is_array($words) ? $words[0] : '';

        return $firstName === '' ? null : ['first_name' => $firstName];
    }
}
