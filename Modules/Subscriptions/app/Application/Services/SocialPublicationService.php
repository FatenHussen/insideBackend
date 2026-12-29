<?php

namespace Modules\Subscriptions\Application\Services;

use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Domain\Contracts\OfficeListingDirectory;
use Modules\Subscriptions\Domain\Exceptions\SubscriptionException;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SocialPublicationRequest;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;

/**
 * D2 — FR-OFC-08 / UC-27 / UC-50 / BR-37.
 *
 * The office's monthly allowance is the package's social publication quota
 * for the subscription month in progress: it renews each month and unused
 * units do not carry over (AC-1). Selection is checked and recorded under a
 * lock on the subscription row, so concurrent selections cannot exceed it.
 *
 * @phpstan-type Quota array{quota: int, used: int, remaining: int, period_start: string, period_end: string}
 */
final class SocialPublicationService
{
    public function __construct(private SubscriptionLifecycle $lifecycle, private NotificationDispatcher $notifications, private OfficeListingDirectory $listings) {}

    /** @return Quota|null Null when the office has no entitled subscription. */
    public function quotaFor(Organization $organization, ?CarbonImmutable $now = null): ?array
    {
        $now ??= CarbonImmutable::now();
        $subscription = $this->lifecycle->entitledSubscriptionFor($organization->id, $now);

        return $subscription === null ? null : $this->quota($subscription, $now);
    }

    /**
     * The given subscription's allowance for the month in progress, counted
     * from its requests, as the package card shows it.
     *
     * @return Quota
     */
    public function quotaOf(Subscription $subscription, ?CarbonImmutable $now = null): array
    {
        return $this->quota($subscription, $now ?? CarbonImmutable::now());
    }

    /**
     * UC-27: creates one request per chosen listing. The whole selection is
     * refused when it does not fit in the month's remaining quota (E1).
     *
     * @param  list<string>  $listingIds
     * @return list<SocialPublicationRequest>
     */
    public function request(Organization $organization, string $userId, array $listingIds, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($organization, $userId, $listingIds, $now): array {
            $subscription = $this->lifecycle->entitledSubscriptionFor($organization->id, $now);
            if (! $subscription instanceof Subscription) {
                throw SubscriptionException::subscriptionNotActive();
            }
            $subscription = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            [$start, $end] = $this->period($subscription, $now);

            if (count($this->listings->publicOfficeListings($organization->id, $listingIds)) !== count($listingIds)) {
                throw SubscriptionException::listingNotPublishable();
            }

            $quota = $this->quota($subscription, $now);
            if (count($listingIds) > $quota['remaining']) {
                throw SubscriptionException::allowanceExhausted();
            }

            $created = [];
            foreach ($listingIds as $listingId) {
                try {
                    $created[] = SocialPublicationRequest::query()->create([
                        'reference' => 'SOC-'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
                        'organization_id' => $organization->id,
                        'subscription_id' => $subscription->id,
                        'listing_id' => $listingId,
                        'requested_by' => $userId,
                        'period_start' => $start,
                        'period_end' => $end,
                        'status' => SocialPublicationRequest::STATUS_NEW,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    throw SubscriptionException::listingAlreadyRequested();
                }
            }

            return $created;
        });
    }

    /** The office withdraws a request the team has not scheduled yet; its unit returns. */
    public function cancel(SocialPublicationRequest $request): SocialPublicationRequest
    {
        return DB::transaction(function () use ($request): SocialPublicationRequest {
            $locked = SocialPublicationRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== SocialPublicationRequest::STATUS_NEW) {
                throw SubscriptionException::socialPublicationTransition();
            }
            $locked->forceFill(['status' => SocialPublicationRequest::STATUS_CANCELLED, 'cancelled_at' => now()])->save();

            return $locked;
        });
    }

    /** UC-50 step 2. */
    public function schedule(SocialPublicationRequest $request, string $staffId, CarbonImmutable $scheduledFor, ?string $note): SocialPublicationRequest
    {
        $scheduled = $this->transition($request, [SocialPublicationRequest::STATUS_NEW, SocialPublicationRequest::STATUS_SCHEDULED], [
            'status' => SocialPublicationRequest::STATUS_SCHEDULED, 'scheduled_for' => $scheduledFor, 'handled_by' => $staffId, 'staff_note' => $note,
        ]);
        $this->notifyOffice($scheduled, 'social_publication.scheduled');

        return $scheduled;
    }

    /** UC-50 steps 3–4: published with the post link, and the office is told. */
    public function publish(SocialPublicationRequest $request, string $staffId, string $postUrl): SocialPublicationRequest
    {
        $published = $this->transition($request, [SocialPublicationRequest::STATUS_NEW, SocialPublicationRequest::STATUS_SCHEDULED], [
            'status' => SocialPublicationRequest::STATUS_PUBLISHED, 'post_url' => $postUrl, 'published_at' => now(), 'handled_by' => $staffId,
        ]);
        $this->notifyOffice($published, 'social_publication.published');

        return $published;
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $changes
     */
    private function transition(SocialPublicationRequest $request, array $from, array $changes): SocialPublicationRequest
    {
        return DB::transaction(function () use ($request, $from, $changes): SocialPublicationRequest {
            $locked = SocialPublicationRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, $from, true)) {
                throw SubscriptionException::socialPublicationTransition();
            }
            $locked->forceFill($changes)->save();

            return $locked;
        });
    }

    private function notifyOffice(SocialPublicationRequest $request, string $type): void
    {
        $ownerId = Organization::query()->whereKey($request->organization_id)->value('owner_user_id');
        $reference = $this->listings->referenceOf($request->listing_id);
        if (is_string($ownerId)) {
            $this->notifications->toCustomer($ownerId, $type, [
                'request_id' => $request->id,
                'listing_reference' => is_string($reference) ? $reference : '',
                'listing_title' => $this->listings->titleOf($request->listing_id) ?? (is_string($reference) ? $reference : ''),
                'scheduled_for' => $request->scheduled_for?->toDateTimeString(),
                'post_url' => $request->post_url,
            ], $type.':'.$request->id.':'.($request->scheduled_for?->getTimestamp() ?? 0));
        }
    }

    /** @return Quota */
    private function quota(Subscription $subscription, CarbonImmutable $now): array
    {
        [$start, $end] = $this->period($subscription, $now);
        $used = SocialPublicationRequest::query()->where('subscription_id', $subscription->id)
            ->where('period_start', $start)->where('status', '!=', SocialPublicationRequest::STATUS_CANCELLED)->count();
        $quota = (int) $subscription->social_publication_quota;

        return [
            'quota' => $quota,
            'used' => $used,
            'remaining' => max(0, $quota - $used),
            'period_start' => $start->toISOString(),
            'period_end' => $end->toISOString(),
        ];
    }

    /**
     * The subscription month containing $now, counted from the subscription
     * start, so each month opens with a full allowance.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(Subscription $subscription, CarbonImmutable $now): array
    {
        $origin = $subscription->starts_at ?? $subscription->activated_at ?? $now;
        $months = max(0, (int) floor($origin->diffInMonths($now)));
        $start = $origin->addMonthsNoOverflow($months);
        if ($start->greaterThan($now)) {
            $start = $origin->addMonthsNoOverflow(max(0, $months - 1));
        }

        return [$start, $start->addMonthsNoOverflow(1)];
    }
}
