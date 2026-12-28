<?php

namespace Modules\Search\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Route;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;

/**
 * An office card in the public office directory. The office's region is
 * attached by the caller as the `region` relation (with its parent loaded),
 * and `listings_count` is selected alongside the row.
 *
 * @mixin Organization
 */
final class PublicOfficeResource extends JsonResource
{
    /** The public cover route belongs to Organizations and may not be registered yet. */
    private const COVER_ROUTE = 'api.v1.public.organizations.cover';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Organization $organization */
        $organization = $this->resource;
        $region = $organization->relationLoaded('region') ? $organization->getRelation('region') : null;
        $coverPath = $organization->getAttribute('cover_path');

        return [
            'id' => $organization->id,
            'slug' => $organization->slug,
            'commercial_name' => $organization->commercial_name,
            'logo_url' => $organization->logo_path ? route('api.v1.public.organizations.logo', $organization->id) : null,
            'cover_url' => is_string($coverPath) && $coverPath !== '' && Route::has(self::COVER_ROUTE)
                ? route(self::COVER_ROUTE, ['organization' => $organization->id])
                : null,
            'region' => $region instanceof Region ? [
                'id' => $region->id,
                'name_ar' => $region->name_ar,
                'name_en' => $region->name_en,
                'governorate' => $region->parent instanceof Region
                    ? ['id' => $region->parent->id, 'name_ar' => $region->parent->name_ar, 'name_en' => $region->parent->name_en]
                    : null,
            ] : null,
            'verified_badge' => PublicListingResource::verifiedBadge($organization->id),
            'listings_count' => (int) $organization->getAttribute('listings_count'),
            'member_since' => $organization->created_at?->toISOString(),
        ];
    }
}
