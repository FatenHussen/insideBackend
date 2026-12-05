<?php

namespace Modules\Search\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;

/**
 * A listing as the public search and detail screens read it.
 *
 * No owner identity or contact number is exposed here. FR-SRCH-08 routes
 * contact through the office contact action, and BR-34 keeps a personal number
 * behind the separately logged reveal, so neither can appear in a public card.
 *
 * @mixin Listing
 */
final class PublicListingResource extends JsonResource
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
            'description' => $listing->description,
            'address_line' => $listing->address_line,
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
            'is_featured' => $listing->isFeatured(),
            'published_at' => $listing->published_at?->toISOString(),
            'images' => $this->whenLoaded('images', fn (): array => $listing->images
                ->map(fn (ListingImage $image): array => [
                    'id' => $image->id,
                    'url' => $this->imageUrl($image),
                    'display_order' => $image->display_order,
                ])->values()->all()),
            // Present only when the caller is an authenticated seeker.
            'is_favorited' => $this->when(
                $listing->getAttribute('is_favorited') !== null,
                fn (): bool => (bool) $listing->getAttribute('is_favorited')
            ),
        ];
    }

    private function imageUrl(ListingImage $image): string
    {
        return route('api.v1.public.listings.images.show', ['listing' => $this->resource->id, 'image' => $image->id]);
    }
}
