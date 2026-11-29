<?php

namespace Modules\Subscriptions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PackageVersionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'package_id' => $this->resource->package_id,
            'version_number' => $this->resource->version_number,
            'name_ar' => $this->resource->name_ar,
            'name_en' => $this->resource->name_en,
            'description_ar' => $this->resource->description_ar,
            'description_en' => $this->resource->description_en,
            'price_amount' => $this->resource->price_amount,
            'price_currency' => $this->resource->price_currency,
            'duration_days' => $this->resource->duration_days,
            'listing_limit' => $this->resource->listing_limit,
            'featured_credit' => $this->resource->featured_credit,
            'social_publication_quota' => $this->resource->social_publication_quota,
            'includes_verified_badge' => $this->resource->includes_verified_badge,
            'includes_search_priority' => $this->resource->includes_search_priority,
            'trial_available' => $this->resource->trial_available,
            'status' => $this->resource->status,
            'published_at' => $this->resource->published_at?->toISOString(),
        ];
    }
}
