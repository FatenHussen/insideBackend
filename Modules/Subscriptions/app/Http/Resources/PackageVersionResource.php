<?php

namespace Modules\Subscriptions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;

/**
 * A package version as offered to offices or administered by staff.
 *
 * `price_per_listing` divides the package price by its active-listing limit
 * with exact decimal arithmetic, rounded half up to two decimals. It is a
 * comparison figure for the package screen, never a charge (GAP-011).
 * `is_current` marks the version of the caller office's entitled
 * subscription; only the office package list supplies that version, so it is
 * false everywhere else. `package_code` is the package's stable code
 * (e.g. basic, professional, elite) the app keys its package styling on.
 *
 * @mixin SubscriptionPackageVersion
 */
final class PackageVersionResource extends JsonResource
{
    public function __construct(mixed $resource, private ?string $currentVersionId = null)
    {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'package_id' => $this->resource->package_id,
            'package_code' => $this->resource->package?->code,
            'version_number' => $this->resource->version_number,
            'name_ar' => $this->resource->name_ar,
            'name_en' => $this->resource->name_en,
            'tagline_ar' => $this->resource->tagline_ar,
            'tagline_en' => $this->resource->tagline_en,
            'description_ar' => $this->resource->description_ar,
            'description_en' => $this->resource->description_en,
            'price_amount' => $this->resource->price_amount,
            'price_currency' => $this->resource->price_currency,
            'price_per_listing' => $this->pricePerListing(),
            'duration_days' => $this->resource->duration_days,
            'listing_limit' => $this->resource->listing_limit,
            'featured_credit' => $this->resource->featured_credit,
            'social_publication_quota' => $this->resource->social_publication_quota,
            'includes_verified_badge' => $this->resource->includes_verified_badge,
            'includes_search_priority' => $this->resource->includes_search_priority,
            'trial_available' => $this->resource->trial_available,
            'status' => $this->resource->status,
            'is_current' => $this->currentVersionId !== null && $this->currentVersionId === $this->resource->id,
            'published_at' => $this->resource->published_at?->toISOString(),
        ];
    }

    /** @return array{amount: string, currency: string}|null */
    private function pricePerListing(): ?array
    {
        $limit = (int) $this->resource->listing_limit;
        if ($limit <= 0) {
            return null;
        }

        $exact = bcdiv((string) $this->resource->price_amount, (string) $limit, 6);

        return ['amount' => bcadd($exact, '0.005', 2), 'currency' => (string) $this->resource->price_currency];
    }
}
