<?php

namespace Modules\Subscriptions\Infrastructure\Entitlements;

use Modules\Organizations\Domain\Contracts\OrganizationEntitlements;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;

/**
 * Resolves package features from the organization's live subscription. The
 * frozen snapshot columns are read, not the current package version, so a later
 * package edit cannot grant or revoke a feature retroactively (FR-ADM-05 AC-2).
 *
 * An expired or merely scheduled subscription grants nothing, which is what
 * makes the badge disappear when a package no longer includes it (FR-OFC-06
 * AC-2) and when a subscription lapses (FR-OFC-05).
 */
final class SubscriptionEntitlements implements OrganizationEntitlements
{
    public function includesVerifiedBadge(string $organizationId): bool
    {
        $subscription = $this->liveSubscription($organizationId);

        return $subscription !== null && $subscription->includes_verified_badge;
    }

    public function includesSearchPriority(string $organizationId): bool
    {
        $subscription = $this->liveSubscription($organizationId);

        return $subscription !== null && $subscription->includes_search_priority;
    }

    private function liveSubscription(string $organizationId): ?Subscription
    {
        $subscription = Subscription::query()
            ->where('organization_id', $organizationId)
            ->where('status', Subscription::STATUS_ACTIVE)
            ->latest('created_at')
            ->first();

        if (! $subscription instanceof Subscription || ! $subscription->grantsEntitlement()) {
            return null;
        }

        return $subscription;
    }
}
