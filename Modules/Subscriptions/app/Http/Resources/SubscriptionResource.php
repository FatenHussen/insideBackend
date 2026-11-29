<?php

namespace Modules\Subscriptions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;

/**
 * FR-OFC-03: the office sees its package, expiry date, active-listing limit,
 * featured credit used/available and social publication quota.
 *
 * Counters are derived from the frozen snapshot columns, not from the live
 * package version, so a later package edit cannot change what this office was
 * promised.
 */
final class SubscriptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Subscription $subscription */
        $subscription = $this->resource;

        return [
            'id' => $subscription->id,
            'organization_id' => $subscription->organization_id,
            'package_version_id' => $subscription->package_version_id,
            'origin' => $subscription->origin,
            'status' => $subscription->status,
            'grants_entitlement' => $subscription->grantsEntitlement(),
            'starts_at' => $subscription->starts_at?->toISOString(),
            'ends_at' => $subscription->ends_at?->toISOString(),
            'activated_at' => $subscription->activated_at?->toISOString(),
            'expired_at' => $subscription->expired_at?->toISOString(),
            'package' => [
                'name_ar' => $subscription->package_snapshot['name_ar'] ?? null,
                'name_en' => $subscription->package_snapshot['name_en'] ?? null,
                'version_number' => $subscription->package_snapshot['version_number'] ?? null,
            ],
            'counters' => [
                'listing_limit' => $subscription->listing_limit,
                'featured_credit' => [
                    'total' => $subscription->featured_credit,
                    'used' => $subscription->consumedUnits(Subscription::FEATURE_FEATURED_LISTING),
                    'remaining' => $subscription->remainingUnits(Subscription::FEATURE_FEATURED_LISTING),
                ],
                'social_publication_quota' => [
                    'total' => $subscription->social_publication_quota,
                    'used' => $subscription->consumedUnits(Subscription::FEATURE_SOCIAL_PUBLICATION),
                    'remaining' => $subscription->remainingUnits(Subscription::FEATURE_SOCIAL_PUBLICATION),
                ],
            ],
            'features' => [
                'verified_badge' => $subscription->includes_verified_badge,
                'search_priority' => $subscription->includes_search_priority,
            ],
        ];
    }
}
