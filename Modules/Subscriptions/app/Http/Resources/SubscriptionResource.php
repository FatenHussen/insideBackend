<?php

namespace Modules\Subscriptions\Http\Resources;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Subscriptions\Application\Services\SocialPublicationService;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackage;

/**
 * FR-OFC-03: the office sees its package, expiry date, active-listing limit,
 * featured credit used/available and social publication quota.
 *
 * Counters are derived from the frozen snapshot columns, not from the live
 * package version, so a later package edit cannot change what this office was
 * promised. Price, package and duration likewise come from the snapshot, and
 * from the subscribed version only when the snapshot lacks them. The period
 * figures (`days_remaining`, `period_progress`) describe the current
 * starts_at → ends_at window for the "current package" card.
 */
final class SubscriptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Subscription $subscription */
        $subscription = $this->resource;
        $now = CarbonImmutable::now();
        $priceAmount = $this->snapshotValue($subscription, 'price_amount');
        // Social posts are counted from the requests of the month in progress (FR-OFC-08), not from feature usages.
        $social = app(SocialPublicationService::class)->quotaOf($subscription, $now);
        $durationDays = $this->snapshotValue($subscription, 'duration_days');

        return [
            'id' => $subscription->id,
            'organization_id' => $subscription->organization_id,
            'package_version_id' => $subscription->package_version_id,
            'package_id' => $this->snapshotValue($subscription, 'package_id'),
            'package_code' => SubscriptionPackage::query()->whereKey($this->snapshotValue($subscription, 'package_id'))->value('code'),
            'origin' => $subscription->origin,
            'status' => $subscription->status,
            'grants_entitlement' => $subscription->grantsEntitlement(),
            'starts_at' => $subscription->starts_at?->toISOString(),
            'ends_at' => $subscription->ends_at?->toISOString(),
            'activated_at' => $subscription->activated_at?->toISOString(),
            'expired_at' => $subscription->expired_at?->toISOString(),
            'price' => $priceAmount === null ? null : [
                'amount' => (string) $priceAmount,
                'currency' => $this->snapshotValue($subscription, 'price_currency'),
            ],
            'duration_days' => $durationDays === null ? null : (int) $durationDays,
            'days_remaining' => $subscription->ends_at === null ? null : max(0, (int) ceil($now->diffInSeconds($subscription->ends_at) / 86400)),
            'period_progress' => $this->periodProgress($subscription, $now),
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
                    'used' => $social['used'],
                    'remaining' => $social['remaining'],
                    'period_end' => $social['period_end'],
                ],
            ],
            'features' => [
                'verified_badge' => $subscription->includes_verified_badge,
                'search_priority' => $subscription->includes_search_priority,
            ],
            'scheduled_change' => $this->scheduledChange($subscription),
        ];
    }

    /**
     * The downgrade waiting for renewal (D2), so the package card can show
     * "moving to X on <date>" and offer to cancel it. Renewal is not automated
     * yet, so a change left pending on an ended subscription is not shown.
     *
     * @return array<string, mixed>|null
     */
    private function scheduledChange(Subscription $subscription): ?array
    {
        $change = $subscription->pendingChange;
        if ($change === null || $subscription->status !== Subscription::STATUS_ACTIVE) {
            return null;
        }
        $target = $change->targetVersion;

        return [
            'id' => $change->id,
            'kind' => 'downgrade',
            'package_version_id' => $change->target_package_version_id,
            'package_id' => $target?->package_id,
            'name_ar' => $target?->name_ar,
            'name_en' => $target?->name_en,
            'listing_limit' => $target?->listing_limit,
            'effective_at' => $change->effective_at->toISOString(),
            'requested_at' => $change->created_at?->toISOString(),
            /** The listings chosen to stay visible; null when the office left it to the newest. */
            'keep_listing_ids' => $change->keep_listing_ids,
        ];
    }

    /** A frozen snapshot value, or the subscribed version's when the snapshot lacks it. */
    private function snapshotValue(Subscription $subscription, string $key): mixed
    {
        return $subscription->package_snapshot[$key] ?? $subscription->packageVersion?->getAttribute($key);
    }

    /** The elapsed fraction (0–1) of the subscription period, or null without a period. */
    private function periodProgress(Subscription $subscription, CarbonImmutable $now): ?float
    {
        if ($subscription->starts_at === null || $subscription->ends_at === null) {
            return null;
        }

        $length = $subscription->starts_at->diffInSeconds($subscription->ends_at);
        if ($length <= 0) {
            return 1.0;
        }

        return round(min(1.0, max(0.0, $subscription->starts_at->diffInSeconds($now) / $length)), 4);
    }
}
