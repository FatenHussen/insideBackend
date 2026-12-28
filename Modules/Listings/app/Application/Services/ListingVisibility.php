<?php

namespace Modules\Listings\Application\Services;

use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Listings\Domain\Events\ListingRestored;
use Modules\Listings\Domain\Events\ListingWithdrawn;
use Modules\Listings\Domain\Exceptions\ListingException;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAvailabilityCheck;
use Modules\Listings\Infrastructure\Persistence\Models\ListingContactTask;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;

/**
 * Visibility and availability (STATE_TRANSITIONS "Listings").
 *
 * A listing can be hidden for several independent reasons at once
 * (availability not confirmed, office package inactive, moderation). Each
 * reason is added and cleared on its own, so renewing a package restores only
 * listings that have no other reason to stay hidden. Nothing is deleted.
 */
final class ListingVisibility
{
    public function __construct(
        private ListingSettings $settings,
        private SubscriptionLifecycle $subscriptions,
        private NotificationDispatcher $notifications,
    ) {}

    /** Adds a hide reason to a row the caller has locked. */
    public function addHideReason(Listing $listing, string $reason, ?CarbonImmutable $now = null): bool
    {
        $reasons = $this->reasons($listing);
        if (in_array($reason, $reasons, true)) {
            return false;
        }

        $wasPublic = $listing->isPubliclyVisible($now);
        $reasons[] = $reason;
        sort($reasons);
        $listing->forceFill(['hidden_reason' => implode(',', $reasons), 'hidden_at' => $listing->hidden_at ?? ($now ?? CarbonImmutable::now())])->save();

        if ($wasPublic) {
            $listingId = $listing->id;
            DB::afterCommit(fn () => event(new ListingWithdrawn($listingId, 'hidden:'.$reason)));
        }

        return true;
    }

    /** Clears one hide reason; the listing reappears only when none remain. */
    public function removeHideReason(Listing $listing, string $reason, ?CarbonImmutable $now = null): bool
    {
        $reasons = $this->reasons($listing);
        if (! in_array($reason, $reasons, true)) {
            return false;
        }

        $remaining = array_values(array_diff($reasons, [$reason]));
        $listing->forceFill([
            'hidden_reason' => $remaining === [] ? null : implode(',', $remaining),
            'hidden_at' => $remaining === [] ? null : $listing->hidden_at,
        ])->save();

        if ($listing->isPubliclyVisible($now)) {
            $listingId = $listing->id;
            DB::afterCommit(fn () => event(new ListingRestored($listingId)));
        }

        return true;
    }

    /** @return list<string> */
    public function reasons(Listing $listing): array
    {
        return $listing->hidden_reason === null || $listing->hidden_reason === '' ? [] : explode(',', $listing->hidden_reason);
    }

    /**
     * FR-OFC-05: an office without an entitled package has its listings
     * hidden; a package restores those without another hide reason, up to
     * its listing limit (AC-2). Newest first come back; the rest stay hidden
     * as over the limit until the office swaps them in.
     *
     * @return array{hidden: int, restored: int, over_limit: int}
     */
    public function syncSubscriptionVisibility(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $result = ['hidden' => 0, 'restored' => 0, 'over_limit' => 0];

        $organizationIds = Listing::query()->where('publisher_type', Listing::PUBLISHER_OFFICE)
            ->whereNotNull('organization_id')->whereNull('archived_at')->distinct()->pluck('organization_id');

        foreach ($organizationIds as $organizationId) {
            $organization = Organization::query()->find($organizationId);
            $subscription = $organization instanceof Organization
                && $organization->account_status === 'active'
                && $organization->verification_status === 'verified'
                ? $this->subscriptions->entitledSubscriptionFor((string) $organizationId, $now)
                : null;

            if ($subscription !== null) {
                $restored = $this->restoreWithinLimit((string) $organizationId, $subscription->listing_limit, $now);
                $result['restored'] += $restored['restored'];
                $result['over_limit'] += $restored['over_limit'];

                continue;
            }

            $ids = Listing::query()->where('organization_id', $organizationId)
                ->where('publisher_type', Listing::PUBLISHER_OFFICE)->whereNull('archived_at')->pluck('id');
            foreach ($ids as $id) {
                $changed = DB::transaction(function () use ($id, $now): bool {
                    $locked = Listing::query()->whereKey($id)->lockForUpdate()->firstOrFail();

                    return $this->addHideReason($locked, Listing::HIDDEN_SUBSCRIPTION, $now);
                });
                if ($changed) {
                    $result['hidden']++;
                }
            }
        }

        return $result;
    }

    /**
     * FR-OFC-05 AC-2: the office brings back a listing its package limit
     * kept hidden, when the limit has room for it.
     *
     * @throws ListingException
     */
    public function showWithinLimit(Listing $listing, ?CarbonImmutable $now = null): Listing
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($listing, $now): Listing {
            // The office row serialises counting against the limit.
            Organization::query()->whereKey($listing->organization_id)->lockForUpdate()->first();
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            if ($locked->archived_at !== null || ! in_array(Listing::HIDDEN_OVER_LIMIT, $this->reasons($locked), true)) {
                throw ListingException::invalidTransition();
            }
            $subscription = $this->subscriptions->entitledSubscriptionFor((string) $locked->organization_id, $now)
                ?? throw ListingException::officeNotEntitled();

            $remaining = array_diff($this->reasons($locked), [Listing::HIDDEN_OVER_LIMIT]);
            if ($remaining === [] && $this->countsTowardLimit($locked)
                && $this->officeActiveCount((string) $locked->organization_id) >= $subscription->listing_limit) {
                throw ListingException::officeLimitReached($subscription->listing_limit);
            }
            $this->removeHideReason($locked, Listing::HIDDEN_OVER_LIMIT, $now);

            return $locked;
        });
    }

    /**
     * FR-OFC-05 AC-2: the office takes a listing off its page to make room
     * for another under its package limit. Nothing is deleted.
     *
     * @throws ListingException
     */
    public function hideToMakeRoom(Listing $listing, ?CarbonImmutable $now = null): Listing
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($listing, $now): Listing {
            $locked = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            if ($locked->archived_at !== null || ! $locked->isOfficeListing() || ! $this->countsTowardLimit($locked)
                || ! $this->addHideReason($locked, Listing::HIDDEN_OVER_LIMIT, $now)) {
                throw ListingException::invalidTransition();
            }

            return $locked;
        });
    }

    /** FR-LST-03 AC-4: listings that take a place under the office's package limit. */
    public function officeActiveCount(string $organizationId, ?string $exceptListingId = null): int
    {
        return Listing::query()->where('organization_id', $organizationId)->where('publisher_type', Listing::PUBLISHER_OFFICE)
            ->whereNull('archived_at')->whereNull('hidden_at')
            ->whereIn('status', [Listing::STATUS_PENDING_REVIEW, Listing::STATUS_PUBLISHED])
            ->when($exceptListingId !== null, fn ($query) => $query->whereKeyNot($exceptListingId))
            ->count();
    }

    /**
     * Lifts the package hide reason from an office's listings, newest first,
     * while the limit has room; past it, the listing stays hidden as over
     * the limit for the office to choose.
     *
     * @return array{restored: int, over_limit: int}
     */
    private function restoreWithinLimit(string $organizationId, int $limit, CarbonImmutable $now): array
    {
        $result = ['restored' => 0, 'over_limit' => 0];
        $ids = Listing::query()->where('organization_id', $organizationId)->where('publisher_type', Listing::PUBLISHER_OFFICE)
            ->whereNull('archived_at')->where('hidden_reason', 'like', '%'.Listing::HIDDEN_SUBSCRIPTION.'%')
            ->orderByDesc('published_at')->orderBy('id')->pluck('id');
        if ($ids->isEmpty()) {
            return $result;
        }

        DB::transaction(function () use ($organizationId, $ids, $limit, $now, &$result): void {
            Organization::query()->whereKey($organizationId)->lockForUpdate()->first();
            $active = $this->officeActiveCount($organizationId);

            foreach ($ids as $id) {
                $locked = Listing::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                $reasons = $this->reasons($locked);
                if (! in_array(Listing::HIDDEN_SUBSCRIPTION, $reasons, true)) {
                    continue;
                }

                $wouldShow = array_diff($reasons, [Listing::HIDDEN_SUBSCRIPTION]) === [] && $this->countsTowardLimit($locked);
                if ($wouldShow && $active >= $limit) {
                    $this->addHideReason($locked, Listing::HIDDEN_OVER_LIMIT, $now);
                    $result['over_limit']++;
                } elseif ($wouldShow) {
                    $active++;
                    $result['restored']++;
                }
                $this->removeHideReason($locked, Listing::HIDDEN_SUBSCRIPTION, $now);
            }
        });

        return $result;
    }

    private function countsTowardLimit(Listing $listing): bool
    {
        return in_array($listing->status, [Listing::STATUS_PENDING_REVIEW, Listing::STATUS_PUBLISHED], true);
    }

    /**
     * FR-LST-06 scheduler pass. Asks every published listing whose 30-day
     * cycle has come due, then applies the outcome to unanswered questions:
     * an office listing is hidden, an owner listing gets a team call task.
     * Unique cycles and the outcome marker make each step happen once.
     *
     * @return array{asked: int, hidden: int, contact_tasks: int}
     */
    public function runAvailabilityCycle(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $result = ['asked' => 0, 'hidden' => 0, 'contact_tasks' => 0];
        $responseDays = $this->settings->get('availability_response_days');

        $dueIds = Listing::query()->where('status', Listing::STATUS_PUBLISHED)->whereNull('archived_at')
            ->whereNotNull('availability_due_at')->where('availability_due_at', '<=', $now)
            ->whereNotIn('id', ListingAvailabilityCheck::query()->whereNull('responded_at')->select('listing_id'))
            ->orderBy('availability_due_at')->pluck('id');

        foreach ($dueIds as $id) {
            $check = DB::transaction(function () use ($id, $now, $responseDays): ?ListingAvailabilityCheck {
                $locked = Listing::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                if ($locked->archived_at !== null || ListingAvailabilityCheck::query()->where('listing_id', $id)->whereNull('responded_at')->exists()) {
                    return null;
                }
                $cycle = (int) ListingAvailabilityCheck::query()->where('listing_id', $id)->max('cycle_number') + 1;

                return ListingAvailabilityCheck::query()->create([
                    'listing_id' => $id,
                    'cycle_number' => $cycle,
                    'asked_at' => $now,
                    'respond_by' => $now->addDays($responseDays),
                ]);
            });

            if ($check instanceof ListingAvailabilityCheck) {
                $listing = Listing::query()->findOrFail($id);
                $this->notifications->toCustomer($listing->owner_user_id, 'listing.availability_question', [
                    'listing_id' => $listing->id,
                    'reference' => $listing->reference,
                    'title' => $listing->title_ar ?? $listing->reference,
                    'check_id' => $check->id,
                ], 'listing.availability_question:'.$check->id);
                $result['asked']++;
            }
        }

        $overdue = ListingAvailabilityCheck::query()->whereNull('responded_at')->whereNull('outcome')
            ->where('respond_by', '<=', $now)->pluck('id');

        foreach ($overdue as $checkId) {
            $outcome = DB::transaction(function () use ($checkId, $now): ?string {
                $check = ListingAvailabilityCheck::query()->whereKey($checkId)->lockForUpdate()->firstOrFail();
                if ($check->responded_at !== null || $check->outcome !== null) {
                    return null;
                }
                $listing = Listing::query()->whereKey($check->listing_id)->lockForUpdate()->firstOrFail();

                if ($listing->isOfficeListing()) {
                    $this->addHideReason($listing, Listing::HIDDEN_AVAILABILITY, $now);
                    $outcome = ListingAvailabilityCheck::OUTCOME_HIDDEN;
                } else {
                    ListingContactTask::query()->create([
                        'listing_id' => $listing->id,
                        'availability_check_id' => $check->id,
                        'status' => ListingContactTask::STATUS_OPEN,
                    ]);
                    $outcome = ListingAvailabilityCheck::OUTCOME_CONTACT_TASK;
                }
                $check->forceFill(['outcome' => $outcome, 'outcome_at' => $now])->save();

                return $outcome;
            });

            if ($outcome === ListingAvailabilityCheck::OUTCOME_HIDDEN) {
                $result['hidden']++;
            } elseif ($outcome === ListingAvailabilityCheck::OUTCOME_CONTACT_TASK) {
                $result['contact_tasks']++;
            }
        }

        return $result;
    }
}
