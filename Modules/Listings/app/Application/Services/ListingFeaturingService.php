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
            if ($locked->isOfficeListing()) {
                $this->assertOfficeNotSuspended((string) $locked->organization_id);
            }
            if (! $locked->isOfficeListing() || ! $locked->isPubliclyVisible($now)) {
                throw ListingException::notFeaturable();
            }
            $active = ListingFeaturing::query()->where('listing_id', $locked->id)->whereNull('cancelled_at')->where('ends_at', '>', $now)->exists();
            if ($active) {
                throw ListingException::alreadyFeatured();
            }

            $subscription = $this->subscriptions->entitledSubscriptionFor((string) $locked->organization_id, $now);
            if (! $subscription instanceof Subscription) {
                throw ListingException::officeNotEntitled('no_package');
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
            if ($featuring->payment_id !== null) {
                throw ListingException::paidFeaturingNotCancellable();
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

    /** The featuring length the administration currently sets (FR-LST-09 AC-1). */
    public function durationDays(): int
    {
        return $this->settings->get('featured_duration_days');
    }

    /**
     * The featuring credit of the subscription a featuring was paid from,
     * counted as the subscription summary counts it (FR-OFC-03).
     *
     * @return array{total: int, used: int, remaining: int}
     */
    public function creditOf(ListingFeaturing $featuring): array
    {
        return $this->credit(Subscription::query()->findOrFail($featuring->subscription_id));
    }

    /**
     * The office's featuring overview: its package credit, the configured
     * duration, and its running and upcoming featurings. Featurings of
     * archived listings are left out, since archiving ends the featuring.
     *
     * @return array{
     *     credit: array{total: int, used: int, remaining: int},
     *     duration_days: int,
     *     active: list<array{listing_id: string, reference: string, title: string|null, starts_at: string, ends_at: string}>,
     *     scheduled: list<array{listing_id: string, reference: string, title: string|null, starts_at: string, ends_at: string}>
     * }
     *
     * @throws ListingException
     */
    public function overview(string $organizationId, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $this->assertOfficeNotSuspended($organizationId);
        $subscription = $this->subscriptions->entitledSubscriptionFor($organizationId, $now);
        if (! $subscription instanceof Subscription) {
            throw ListingException::officeNotEntitled('no_package');
        }

        $featurings = ListingFeaturing::query()->where('organization_id', $organizationId)
            ->whereNull('cancelled_at')->where('ends_at', '>', $now)
            ->orderBy('starts_at')->orderBy('id')->get();
        $listings = Listing::query()->whereIn('id', $featurings->pluck('listing_id')->unique()->values())
            ->whereNull('archived_at')->get()->keyBy('id');

        $active = [];
        $scheduled = [];
        foreach ($featurings as $featuring) {
            $listing = $listings->get($featuring->listing_id);
            if (! $listing instanceof Listing) {
                continue;
            }
            $entry = [
                'listing_id' => $listing->id,
                'reference' => $listing->reference,
                'title' => $listing->title_ar,
                'starts_at' => $featuring->starts_at->toISOString(),
                'ends_at' => $featuring->ends_at->toISOString(),
            ];
            if ($featuring->starts_at->greaterThan($now)) {
                $scheduled[] = $entry;
            } else {
                $active[] = $entry;
            }
        }

        return [
            'credit' => $this->credit($subscription),
            'duration_days' => $this->durationDays(),
            'active' => $active,
            'scheduled' => $scheduled,
        ];
    }

    /** @return array{total: int, used: int, remaining: int} */
    private function credit(Subscription $subscription): array
    {
        return [
            'total' => $subscription->featured_credit,
            'used' => $subscription->consumedUnits(Subscription::FEATURE_FEATURED_LISTING),
            'remaining' => $subscription->remainingUnits(Subscription::FEATURE_FEATURED_LISTING),
        ];
    }

    /** @throws ListingException */
    private function assertOfficeNotSuspended(string $organizationId): void
    {
        if (DB::table('organizations')->where('id', $organizationId)->value('account_status') === 'suspended') {
            throw ListingException::organizationSuspended();
        }
    }
}
