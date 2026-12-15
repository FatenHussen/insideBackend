<?php

namespace Modules\Subscriptions\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Domain\Contracts\LaunchSchedule;
use Modules\Subscriptions\Domain\Exceptions\SubscriptionException;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionEvent;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionExpiryNotice;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionFeatureUsage;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionTrialEligibility;

/**
 * State-changing subscription operations. Every claim or consumption runs in a
 * transaction that locks a stable parent row before counting, with a unique
 * constraint as the second line of defence, per the concurrency rules in
 * DATABASE_DESIGN.
 *
 * This service performs no pricing arithmetic. Package-change quotes and
 * scheduled downgrades (BR-30/UC-26) live in SubscriptionChanges behind the D2
 * gate; charging stays with the payment flow.
 */
final class SubscriptionLifecycle
{
    /** One calendar month of free trial (FR-OFC-02). */
    private const TRIAL_MONTHS = 1;

    public function __construct(private LaunchSchedule $launchSchedule) {}

    /**
     * Claim the one-time trial for an office. Eligibility is keyed by the
     * canonical commercial-registration hash, so a second organization created
     * for the same registration cannot claim it again (FR-OFC-02 AC-1).
     *
     * A trial claimed before the launch date is scheduled to start on launch
     * day; otherwise it starts now (BR-14).
     *
     * @throws SubscriptionException
     */
    public function claimTrial(Organization $organization, SubscriptionPackageVersion $version, ?CarbonImmutable $now = null): Subscription
    {
        $now ??= CarbonImmutable::now();

        if (! $version->isPublished()) {
            throw SubscriptionException::packageVersionNotPublished();
        }
        if (! $version->trial_available) {
            throw SubscriptionException::trialNotAvailableForPackage();
        }
        if ($organization->verification_status !== 'verified') {
            throw SubscriptionException::organizationNotVerified();
        }

        // The registration number is optional until verification, so an office
        // may reach this point without one on record.
        $registrationHash = $organization->commercial_registration_hash;
        if ($registrationHash === null || $registrationHash === '') {
            throw SubscriptionException::missingCommercialRegistration();
        }

        try {
            return DB::transaction(function () use ($organization, $version, $now, $registrationHash): Subscription {
                // Lock the organization row so two concurrent claims for the
                // same office serialize instead of both counting zero trials.
                $locked = Organization::query()->whereKey($organization->getKey())->lockForUpdate()->firstOrFail();

                if (SubscriptionTrialEligibility::query()->where('commercial_registration_hash', $registrationHash)->exists()) {
                    throw SubscriptionException::trialAlreadyClaimed();
                }
                if ($this->hasLiveSubscription($locked->id)) {
                    throw SubscriptionException::activeSubscriptionExists();
                }

                $launchAt = $this->launchSchedule->launchAt();
                $beforeLaunch = $this->launchSchedule->isBeforeLaunch($now);
                $startsAt = $beforeLaunch && $launchAt !== null ? $launchAt : $now;

                $subscription = $this->createSubscription(
                    organizationId: $locked->id,
                    version: $version,
                    origin: Subscription::ORIGIN_TRIAL,
                    status: $beforeLaunch ? Subscription::STATUS_SCHEDULED : Subscription::STATUS_ACTIVE,
                    startsAt: $startsAt,
                    endsAt: $startsAt->addMonths(self::TRIAL_MONTHS),
                    activatedAt: $beforeLaunch ? null : $now,
                    activationReason: null,
                    activatedBy: null,
                );

                SubscriptionTrialEligibility::query()->create([
                    'commercial_registration_hash' => $registrationHash,
                    'organization_id' => $locked->id,
                    'claimed_subscription_id' => $subscription->id,
                    'claimed_at' => $now,
                ]);

                $this->recordEvent($subscription, 'subscription.trial_claimed', [
                    'scheduled_for_launch' => $beforeLaunch,
                    'starts_at' => $startsAt->toISOString(),
                ], $now);

                return $subscription;
            });
        } catch (UniqueConstraintViolationException) {
            // The unique registration hash index caught a concurrent claim.
            throw SubscriptionException::trialAlreadyClaimed();
        }
    }

    /**
     * FR-ADM-07: an administrator activates a package for an office manually,
     * recording the package, the duration and the reason.
     *
     * @throws SubscriptionException
     */
    public function activateManually(Organization $organization, SubscriptionPackageVersion $version, int $durationDays, string $reason, Authenticatable $staff, ?CarbonImmutable $now = null): Subscription
    {
        $now ??= CarbonImmutable::now();

        if (! $version->isPublished()) {
            throw SubscriptionException::packageVersionNotPublished();
        }

        return DB::transaction(function () use ($organization, $version, $durationDays, $reason, $staff, $now): Subscription {
            $locked = Organization::query()->whereKey($organization->getKey())->lockForUpdate()->firstOrFail();

            if ($this->hasLiveSubscription($locked->id)) {
                throw SubscriptionException::activeSubscriptionExists();
            }

            $subscription = $this->createSubscription(
                organizationId: $locked->id,
                version: $version,
                origin: Subscription::ORIGIN_MANUAL,
                status: Subscription::STATUS_ACTIVE,
                startsAt: $now,
                endsAt: $now->addDays($durationDays),
                activatedAt: $now,
                activationReason: $reason,
                activatedBy: (string) $staff->getAuthIdentifier(),
            );

            $this->recordEvent($subscription, 'subscription.activated_manually', [
                'duration_days' => $durationDays,
                'reason' => $reason,
            ], $now);

            return $subscription;
        });
    }

    /**
     * Consume featured-listing credit or social publication quota. The
     * idempotency key makes a retry return the existing usage rather than
     * deducting a second unit.
     *
     * @throws SubscriptionException
     */
    public function consumeFeature(Subscription $subscription, string $feature, string $idempotencyKey, int $quantity = 1, ?string $targetId = null, ?CarbonImmutable $now = null): SubscriptionFeatureUsage
    {
        $now ??= CarbonImmutable::now();

        if ($quantity < 1) {
            throw SubscriptionException::invalidQuantity();
        }
        if (! in_array($feature, [Subscription::FEATURE_FEATURED_LISTING, Subscription::FEATURE_SOCIAL_PUBLICATION], true)) {
            throw SubscriptionException::unknownFeature();
        }

        try {
            return DB::transaction(function () use ($subscription, $feature, $idempotencyKey, $quantity, $targetId, $now): SubscriptionFeatureUsage {
                // Lock the subscription row: the allowance lives on it, so this
                // serializes concurrent consumption of the same balance.
                $locked = Subscription::query()->whereKey($subscription->getKey())->lockForUpdate()->firstOrFail();

                $existing = SubscriptionFeatureUsage::query()
                    ->where('subscription_id', $locked->id)
                    ->where('feature', $feature)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();
                if ($existing instanceof SubscriptionFeatureUsage) {
                    return $existing;
                }

                if (! $locked->grantsEntitlement($now)) {
                    throw SubscriptionException::subscriptionNotActive();
                }
                if ($locked->remainingUnits($feature) < $quantity) {
                    throw SubscriptionException::allowanceExhausted();
                }

                return SubscriptionFeatureUsage::query()->create([
                    'subscription_id' => $locked->id,
                    'feature' => $feature,
                    'quantity' => $quantity,
                    'target_id' => $targetId,
                    'idempotency_key' => $idempotencyKey,
                    'consumed_at' => $now,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $existing = SubscriptionFeatureUsage::query()
                ->where('subscription_id', $subscription->id)
                ->where('feature', $feature)
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing instanceof SubscriptionFeatureUsage) {
                return $existing;
            }
            throw SubscriptionException::allowanceExhausted();
        }
    }

    /**
     * FR-LST-09 AC-2: return a consumed unit. The usage row is marked reversed
     * rather than deleted; reversing twice is a no-op.
     */
    public function reverseFeatureUsage(string $usageId, string $reason, ?CarbonImmutable $now = null): SubscriptionFeatureUsage
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($usageId, $reason, $now): SubscriptionFeatureUsage {
            $usage = SubscriptionFeatureUsage::query()->whereKey($usageId)->lockForUpdate()->firstOrFail();
            if ($usage->reversed_at === null) {
                $usage->forceFill(['reversed_at' => $now, 'reversal_reason' => mb_substr($reason, 0, 200)])->save();
            }

            return $usage;
        });
    }

    /** The subscription currently granting entitlement to an office, if any. */
    public function entitledSubscriptionFor(string $organizationId, ?CarbonImmutable $at = null): ?Subscription
    {
        $at ??= CarbonImmutable::now();

        return Subscription::query()
            ->where('organization_id', $organizationId)
            ->where('status', Subscription::STATUS_ACTIVE)
            ->orderByDesc('starts_at')
            ->get()
            ->first(fn (Subscription $subscription): bool => $subscription->grantsEntitlement($at));
    }

    /**
     * Start scheduled prelaunch subscriptions whose launch day has arrived
     * (BR-14). Processing is idempotent: an already-started subscription is not
     * matched again.
     *
     * @return int Number of subscriptions started.
     */
    public function startDueScheduledSubscriptions(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $started = 0;

        Subscription::query()
            ->where('status', Subscription::STATUS_SCHEDULED)
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', $now)
            ->orderBy('id')
            ->each(function (Subscription $subscription) use ($now, &$started): void {
                $changed = DB::transaction(function () use ($subscription, $now): bool {
                    $locked = Subscription::query()->whereKey($subscription->getKey())->lockForUpdate()->first();
                    if (! $locked instanceof Subscription || $locked->status !== Subscription::STATUS_SCHEDULED) {
                        return false;
                    }
                    $locked->forceFill(['status' => Subscription::STATUS_ACTIVE, 'activated_at' => $now])->save();
                    $this->recordEvent($locked, 'subscription.started_at_launch', [], $now);

                    return true;
                });
                if ($changed) {
                    $started++;
                }
            });

        return $started;
    }

    /**
     * FR-OFC-05: expire subscriptions past their end date. Listings are hidden
     * by the Listings module reading entitlement, never deleted here. Marking
     * is idempotent so a rerun does not re-expire.
     *
     * @return int Number of subscriptions expired.
     */
    public function expireDueSubscriptions(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $expired = 0;

        Subscription::query()
            ->where('status', Subscription::STATUS_ACTIVE)
            ->whereNotNull('ends_at')
            ->where('ends_at', '<=', $now)
            ->orderBy('id')
            ->each(function (Subscription $subscription) use ($now, &$expired): void {
                $changed = DB::transaction(function () use ($subscription, $now): bool {
                    $locked = Subscription::query()->whereKey($subscription->getKey())->lockForUpdate()->first();
                    if (! $locked instanceof Subscription || $locked->status !== Subscription::STATUS_ACTIVE) {
                        return false;
                    }
                    $locked->forceFill(['status' => Subscription::STATUS_EXPIRED, 'expired_at' => $now])->save();
                    $this->recordEvent($locked, 'subscription.expired', [], $now);

                    return true;
                });
                if ($changed) {
                    $expired++;
                }
            });

        return $expired;
    }

    /**
     * FR-OFC-04: record that an expiry notice is due, deduplicated per
     * subscription and notice kind. Actual delivery belongs to Notifications;
     * this only claims the notice so a rerun cannot notify twice.
     *
     * @return list<array{subscription_id: string, notice_kind: string}> Notices newly claimed.
     */
    public function claimDueExpiryNotices(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        /** @var list<array{subscription_id: string, notice_kind: string}> $claimed */
        $claimed = [];

        foreach ([SubscriptionExpiryNotice::KIND_SEVEN_DAYS => 7, SubscriptionExpiryNotice::KIND_ONE_DAY => 1] as $kind => $days) {
            $due = Subscription::query()
                ->where('status', Subscription::STATUS_ACTIVE)
                ->whereNotNull('ends_at')
                ->where('ends_at', '>', $now)
                ->where('ends_at', '<=', $now->addDays($days))
                ->orderBy('id')
                ->get();

            foreach ($due as $subscription) {
                if ($this->claimNotice($subscription, (string) $kind, $now)) {
                    $claimed[] = ['subscription_id' => $subscription->id, 'notice_kind' => (string) $kind];
                }
            }
        }

        return $claimed;
    }

    private function claimNotice(Subscription $subscription, string $kind, CarbonImmutable $now): bool
    {
        try {
            SubscriptionExpiryNotice::query()->create([
                'subscription_id' => $subscription->id,
                'notice_kind' => $kind,
                'dispatched_at' => $now,
            ]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    /** A scheduled or active subscription blocks a new one for the same office. */
    private function hasLiveSubscription(string $organizationId): bool
    {
        return Subscription::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', [Subscription::STATUS_SCHEDULED, Subscription::STATUS_ACTIVE])
            ->exists();
    }

    private function createSubscription(string $organizationId, SubscriptionPackageVersion $version, string $origin, string $status, CarbonImmutable $startsAt, CarbonImmutable $endsAt, ?CarbonImmutable $activatedAt, ?string $activationReason, ?string $activatedBy): Subscription
    {
        $snapshot = $version->entitlementSnapshot();

        $subscription = new Subscription;
        $subscription->forceFill([
            'id' => (string) Str::uuid(),
            'organization_id' => $organizationId,
            'package_version_id' => $version->id,
            'origin' => $origin,
            'status' => $status,
            'package_snapshot' => $snapshot,
            'listing_limit' => $version->listing_limit,
            'featured_credit' => $version->featured_credit,
            'social_publication_quota' => $version->social_publication_quota,
            'includes_verified_badge' => $version->includes_verified_badge,
            'includes_search_priority' => $version->includes_search_priority,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'activated_at' => $activatedAt,
            'activation_reason' => $activationReason,
            'activated_by' => $activatedBy,
        ]);
        $subscription->save();

        return $subscription;
    }

    /** @param  array<string, mixed>  $metadata */
    private function recordEvent(Subscription $subscription, string $event, array $metadata, CarbonImmutable $now): void
    {
        SubscriptionEvent::query()->create([
            'subscription_id' => $subscription->id,
            'event' => $event,
            'metadata' => $metadata === [] ? null : $metadata,
            'occurred_at' => $now,
        ]);
    }
}
