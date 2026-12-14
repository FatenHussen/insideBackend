<?php

namespace Modules\Search\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingImage;
use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * A listing as the public search and detail screens read it.
 *
 * No owner identity or contact number is exposed. An owner listing is
 * presented as INSIDE's (FR-LST-02) and its contact goes to the INSIDE team
 * after sign-in (FR-SRCH-06). An office listing carries the office's public
 * profile and number (FR-LST-03 AC-3, FR-SRCH-05).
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
            'publisher' => $this->publisher($listing),
            // FR-SRCH-08: a stable public link that opens the app or the web.
            'share_url' => rtrim((string) config('inside.share_base_url'), '/').'/listings/'.$listing->reference,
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

    /** @return array<string, mixed> */
    private function publisher(Listing $listing): array
    {
        $organization = $listing->isOfficeListing()
            ? ($listing->relationLoaded('organization') ? $listing->organization : Organization::query()->find($listing->organization_id))
            : null;

        if (! $organization instanceof Organization) {
            return [
                'type' => 'inside',
                'name' => 'INSIDE',
                // FR-SRCH-06 AC-1: contact buttons need sign-in and create an inquiry.
                'contact' => ['requires_sign_in' => true, 'via' => 'inquiry'],
            ];
        }

        $numbers = is_array($organization->contact_numbers) ? array_values($organization->contact_numbers) : [];

        return [
            'type' => 'office',
            'id' => $organization->id,
            'slug' => $organization->slug,
            'name' => $organization->commercial_name,
            'logo_url' => $organization->logo_path ? route('api.v1.public.organizations.logo', $organization->id) : null,
            'verified_badge' => $this->verifiedBadge($organization->id),
            'contact' => ['requires_sign_in' => false, 'via' => 'direct', 'phone' => $numbers[0] ?? null],
        ];
    }

    /**
     * The badge depends on the office's live package. It is resolved once per
     * office per request, so a page of one office's listings costs one lookup.
     */
    private function verifiedBadge(string $organizationId): bool
    {
        $request = request();
        /** @var array<string, bool> $memo */
        $memo = $request->attributes->get('inside.verified_badges', []);
        if (! array_key_exists($organizationId, $memo)) {
            $memo[$organizationId] = app(OrganizationEntitlements::class)->includesVerifiedBadge($organizationId);
            $request->attributes->set('inside.verified_badges', $memo);
        }

        return $memo[$organizationId];
    }

    private function imageUrl(ListingImage $image): string
    {
        return route('api.v1.public.listings.images.show', ['listing' => $this->resource->id, 'image' => $image->id]);
    }
}
