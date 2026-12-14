<?php

namespace Modules\Listings\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Listings\Domain\Exceptions\ListingException;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFeaturing;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Domain\Exceptions\SubscriptionException;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;

/**
 * FR-LST-09 D1: an office features a published listing from its package's
 * featuring credit, for the duration the administration sets. The credit is
 * consumed on activation (idempotently, keyed by the featuring) and returned
 * if the featuring is cancelled before it starts. Owner paid featuring is D2
 * and is deliberately absent.
 */
final class ListingFeaturingService
{
    public function __construct(private SubscriptionLifecycle $subscriptions, private ListingSettings $settings) {}

    /** @throws ListingException|SubscriptionException */
    public function feature(Listing $listing, ?CarbonImmutable $startsAt = null, ?CarbonImmutable $now = null): ListingFeaturing
    {
        $now ??= CarbonImmutable::now();
        $startsAt = $startsAt === null || $startsAt->lessThan($now) ? $now : $startsAt;

        return DB::transaction(function () use ($listing, $startsAt, $now): ListingFeaturing {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOfficeListing() || ! $locked->isPubliclyVisible($now)) {
                throw ListingException::notFeaturable();
            }
            $active = ListingFeaturing::query()->where('listing_id', $locked->id)->whereNull('cancelled_at')->where('ends_at', '>', $now)->exists();
            if ($active) {
                throw ListingException::alreadyFeatured();
            }

            $subscription = $this->subscriptions->entitledSubscriptionFor((string) $locked->organization_id, $now);
            if (! $subscription instanceof Subscription) {
                throw ListingException::officeNotEntitled();
            }

            $featuring = ListingFeaturing::query()->create([
                'listing_id' => $locked->id,
                'organization_id' => $locked->organization_id,
                'subscription_id' => $subscription->id,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addDays($this->settings->get('featured_duration_days')),
            ]);

            $usage = $this->subscriptions->consumeFeature(
                $subscription, Subscription::FEATURE_FEATURED_LISTING, 'listing-featuring:'.$featuring->id, 1, $locked->id, $now,
            );
            $featuring->forceFill(['feature_usage_id' => $usage->id])->save();
            $locked->forceFill(['featured_from' => $featuring->starts_at, 'featured_until' => $featuring->ends_at])->save();

            return $featuring;
        });
    }

    /**
     * Cancels the current featuring. Before its start the credit is returned
     * (FR-LST-09 AC-2); once started, cancelling only ends the window.
     */
    public function cancel(Listing $listing, ?CarbonImmutable $now = null): ListingFeaturing
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($listing, $now): ListingFeaturing {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $featuring = ListingFeaturing::query()->where('listing_id', $locked->id)->whereNull('cancelled_at')
                ->where('ends_at', '>', $now)->lockForUpdate()->first();
            if (! $featuring instanceof ListingFeaturing) {
                throw ListingException::invalidTransition();
            }

            $beforeStart = $featuring->starts_at->greaterThan($now);
            if ($beforeStart && $featuring->feature_usage_id !== null) {
                $this->subscriptions->reverseFeatureUsage($featuring->feature_usage_id, 'featuring cancelled before start', $now);
            }
            $featuring->forceFill(['cancelled_at' => $now, 'credit_returned' => $beforeStart])->save();
            $locked->forceFill(['featured_from' => null, 'featured_until' => null])->save();

            return $featuring;
        });
    }

    public function current(Listing $listing, ?CarbonImmutable $now = null): ?ListingFeaturing
    {
        $now ??= CarbonImmutable::now();

        return ListingFeaturing::query()->where('listing_id', $listing->id)->whereNull('cancelled_at')
            ->where('ends_at', '>', $now)->orderBy('starts_at')->first();
    }
}
