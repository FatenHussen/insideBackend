<?php

namespace Modules\PropertyRequests\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;

/**
 * The public-safe card of a matched or offered listing. Only fields the public
 * search already shows are included: no owner identity, owner id or contact
 * number (BR-34, FR-SRCH-08). Contact goes through the listing's own public
 * contact action (UC-14 A2).
 *
 * @mixin Listing
 */
final class MatchedListingResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Listing $listing */
        $listing = $this->resource;

        return [
            'id' => $listing->id,
            'reference' => $listing->reference,
            'title' => $listing->title_ar,
            'title_en' => $listing->title_en,
            'price' => [
                'amount' => $listing->price_amount,
                'currency' => $listing->price_currency,
            ],
            'property_type_id' => $listing->property_type_id,
            'purpose_id' => $listing->purpose_id,
            'region_id' => $listing->region_id,
            'neighborhood_id' => $listing->neighborhood_id,
            'attributes' => [
                'rooms' => $listing->rooms,
                'bathrooms' => $listing->bathrooms,
                'floor' => $listing->floor,
                'furnishing' => $listing->furnishing,
                'area_sqm' => $listing->area_sqm,
            ],
            'published_at' => $listing->published_at?->toISOString(),
            'cover_image_url' => $this->whenLoaded('images', fn (): ?string => $this->coverImageUrl($listing)),
        ];
    }

    private function coverImageUrl(Listing $listing): ?string
    {
        $image = $listing->images->first();
        if (! $image instanceof ListingImage || ! Route::has('api.v1.public.listings.images.show')) {
            return null;
        }

        return route('api.v1.public.listings.images.show', ['listing' => $listing->id, 'image' => $image->id]);
    }
}
