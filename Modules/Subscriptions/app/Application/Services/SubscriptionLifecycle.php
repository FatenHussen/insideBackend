<?php

namespace Modules\Subscriptions\Application\Services;

use App\Shared\Contracts\OrganizationEntitlementParticipant;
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
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionScheduledChange;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionTrialEligibility;
use Throwable;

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

    /** Events after which what the office may publish has changed. */
    private const ENTITLEMENT_EVENTS = [
        'subscription.trial_claimed', 'subscription.activated_manually', 'subscription.activated_by_payment',
        'subscription.upgraded_by_payment', 'subscription.renewed_by_payment', 'subscription.started', 'subscription.started_at_launch', 'subscription.expired',
    ];

    public function __construct(private LaunchSchedule $launchSchedule) {}

    /**
     * Claim the one-time trial for an office. Eligibility is keyed by the
     * canonical commercial-registration hash, so a second organization created
     * for the same registration cannot claim it again (FR-OFC-02 AC-1). The
     * number is optional at approval (an office may work under a licence or a
     * contract), so the owner's account is a key too: one trial per owner.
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
        if ($organization->account_status !== 'active') {
            throw SubscriptionException::organizationSuspended();
        }
        if ($organization->verification_status !== 'verified') {
            throw SubscriptionException::organizationNotVerified();
        }

        $registrationHash = $organization->commercial_registration_hash;
        $registrationHash = $registrationHash === '' ? null : $registrationHash;

        try {
            return DB::transaction(function () use ($organization, $version, $now, $registrationHash): Subscription {
                // Lock the organization row so two concurrent claims for the
                // same office serialize instead of both counting zero trials.
                $locked = Organization::query()->whereKey($organization->getKey())->lockForUpdate()->firstOrFail();

                $claimed = SubscriptionTrialEligibility::query()
                    ->where(fn ($claims) => $claims->where('owner_user_id', $locked->owner_user_id)
                        ->when($registrationHash !== null, fn ($byRegistration) => $byRegistration->orWhere('commercial_registration_hash', $registrationHash)))
                    ->exists();
                if ($claimed) {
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
                    'owner_user_id' => $locked->owner_user_id,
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
            // The unique registration or owner index caught a concurrent claim.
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
     * UC-26 (D2): a new package bought online starts now for the version's
     * duration, once the gateway confirmed the payment.
     *
     * @throws SubscriptionException
     */
    public function activatePaid(string $organizationId, SubscriptionPackageVersion $version, string $paymentId, ?CarbonImmutable $now = null): Subscription
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($organizationId, $version, $paymentId, $now): Subscription {
            $locked = Organization::query()->whereKey($organizationId)->lockForUpdate()->firstOrFail();
            if ($this->hasLiveSubscription($locked->id)) {
                throw SubscriptionException::activeSubscriptionExists();
            }

            $subscription = $this->createSubscription(
                organizationId: $locked->id,
                version: $version,
                origin: Subscription::ORIGIN_PAID,
                status: Subscription::STATUS_ACTIVE,
                startsAt: $now,
                endsAt: $now->addDays($version->duration_days),
                activatedAt: $now,
                activationReason: null,
                activatedBy: null,
            );
            $this->recordEvent($subscription, 'subscription.activated_by_payment', ['payment_id' => $paymentId], $now);

            return $subscription;
        });
    }

    /**
     * UC-26 (D2): a paid renewal is the next period, starting when the current
     * one ends (or now if it already ended). Renewing into the package of a
     * pending downgrade applies that downgrade; renewing into any other
     * package replaces it.
     *
     * @throws SubscriptionException
     */
    public function renewPaid(Subscription $current, SubscriptionPackageVersion $version, string $paymentId, ?CarbonImmutable $now = null): Subscription
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($current, $version, $paymentId, $now): Subscription {
            $locked = Organization::query()->whereKey($current->organization_id)->lockForUpdate()->firstOrFail();
            if (Subscription::query()->where('organization_id', $locked->id)->where('status', Subscription::STATUS_SCHEDULED)->exists()) {
                throw SubscriptionException::renewalAlreadyScheduled();
            }

            $startsAt = $current->ends_at !== null && $current->ends_at->greaterThan($now) ? $current->ends_at : $now;
            $startsNow = ! $startsAt->greaterThan($now);
            $renewal = $this->createSubscription(
                organizationId: $locked->id,
                version: $version,
                origin: Subscription::ORIGIN_PAID,
                status: $startsNow ? Subscription::STATUS_ACTIVE : Subscription::STATUS_SCHEDULED,
                startsAt: $startsAt,
                endsAt: $startsAt->addDays($version->duration_days),
                activatedAt: $startsNow ? $now : null,
                activationReason: null,
                activatedBy: null,
            );
            $this->recordEvent($renewal, 'subscription.renewed_by_payment', ['payment_id' => $paymentId, 'previous_subscription_id' => $current->id], $now);

            $pending = SubscriptionScheduledChange::query()->where('subscription_id', $current->id)
                ->where('status', SubscriptionScheduledChange::STATUS_PENDING)->lockForUpdate()->get();
            foreach ($pending as $change) {
                $applied = $change->target_package_version_id === $version->id;
                $change->forceFill($applied
                    ? ['status' => SubscriptionScheduledChange::STATUS_APPLIED, 'applied_at' => $now, 'applied_subscription_id' => $renewal->id]
                    : ['status' => SubscriptionScheduledChange::STATUS_CANCELLED, 'cancelled_at' => $now])->save();
                $this->recordEvent($current, $applied ? 'subscription.downgrade_applied' : 'subscription.downgrade_cancelled', [
                    'scheduled_change_id' => $change->id, 'renewal_subscription_id' => $renewal->id,
                ], $now);
            }

            return $renewal;
        });
    }

    /**
     * BR-30 / UC-26 A1 (D2): a paid upgrade applies at once to the running
     * subscription. Its period stays; the entitlements become the higher
     * package's, and what was already used still counts. A pending downgrade
     * no longer makes sense and is cancelled.
     *
     * @throws SubscriptionException
     */
    public function upgradePaid(Subscription $current, SubscriptionPackageVersion $version, string $paymentId, ?CarbonImmutable $now = null): Subscription
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($current, $version, $paymentId, $now): Subscription {
            $locked = Subscription::query()->whereKey($current->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Subscription::STATUS_ACTIVE || ! $locked->grantsEntitlement($now)) {
                throw SubscriptionException::subscriptionNotActive();
            }

            $from = $locked->package_version_id;
            $locked->forceFill([
                'package_version_id' => $version->id,
                'package_snapshot' => $version->entitlementSnapshot(),
                'listing_limit' => $version->listing_limit,
                'featured_credit' => $version->featured_credit,
                'social_publication_quota' => $version->social_publication_quota,
                'includes_verified_badge' => $version->includes_verified_badge,
                'includes_search_priority' => $version->includes_search_priority,
            ])->save();
            $this->recordEvent($locked, 'subscription.upgraded_by_payment', [
                'payment_id' => $paymentId, 'from_package_version_id' => $from, 'to_package_version_id' => $version->id,
            ], $now);

            $pending = SubscriptionScheduledChange::query()->where('subscription_id', $locked->id)
                ->where('status', SubscriptionScheduledChange::STATUS_PENDING)->lockForUpdate()->get();
            foreach ($pending as $change) {
                $change->forceFill(['status' => SubscriptionScheduledChange::STATUS_CANCELLED, 'cancelled_at' => $now])->save();
                $this->recordEvent($locked, 'subscription.downgrade_cancelled', ['scheduled_change_id' => $change->id, 'reason' => 'upgraded'], $now);
            }

            return $locked;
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

    /**
     * The subscription currently granting entitlement to an office, if any.
     *
     * A paid renewal waits as scheduled until the hourly lifecycle run starts
     * it. So that the office is never without its package in between, a
     * renewal whose start has arrived is started here, the same way that run
     * would start it.
     */
    public function entitledSubscriptionFor(string $organizationId, ?CarbonImmutable $at = null): ?Subscription
    {
        $at ??= CarbonImmutable::now();

        $entitled = $this->activeEntitlementFor($organizationId, $at);
        if ($entitled === null && ! $at->isFuture() && $this->startDueScheduledSubscriptions($at, $organizationId) > 0) {
            $entitled = $this->activeEntitlementFor($organizationId, $at);
        }

        return $entitled;
    }

    private function activeEntitlementFor(string $organizationId, CarbonImmutable $at): ?Subscription
    {
        return Subscription::query()
            ->where('organization_id', $organizationId)
            ->where('status', Subscription::STATUS_ACTIVE)
            ->orderByDesc('starts_at')
            ->get()
            ->first(fn (Subscription $subscription): bool => $subscription->grantsEntitlement($at));
    }

    /**
     * Start scheduled subscriptions whose start has arrived: prelaunch trials
     * on launch day (BR-14) and paid renewals when the previous period ends.
     * Processing is idempotent: an already-started subscription is not
     * matched again.
     *
     * @param  string|null  $organizationId  Limit the run to one office.
     * @return int Number of subscriptions started.
     */
    public function startDueScheduledSubscriptions(?CarbonImmutable $now = null, ?string $organizationId = null): int
    {
        $now ??= CarbonImmutable::now();
        $started = 0;

        Subscription::query()
            ->where('status', Subscription::STATUS_SCHEDULED)
            ->when($organizationId !== null, fn ($query) => $query->where('organization_id', $organizationId))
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
                    $this->recordEvent($locked, $locked->origin === Subscription::ORIGIN_PAID ? 'subscription.started' : 'subscription.started_at_launch', [], $now);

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
     * this only claims the notice so a rerun cannot notify twice. An office
     * that already paid its renewal has nothing ending, so it is not reminded.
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
                ->whereNotExists(fn ($renewal) => $renewal->selectRaw('1')->from('subscriptions as renewals')
                    ->whereColumn('renewals.organization_id', 'subscriptions.organization_id')
                    ->where('renewals.status', Subscription::STATUS_SCHEDULED))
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

    /**
     * The listings the office chose to keep visible when the downgrade that
     * became this subscription applied (Figma 1:15335); empty otherwise.
     *
     * @return list<string>
     */
    public function keptListingIdsFor(Subscription $subscription): array
    {
        $kept = SubscriptionScheduledChange::query()->where('applied_subscription_id', $subscription->id)
            ->where('status', SubscriptionScheduledChange::STATUS_APPLIED)->latest('applied_at')->value('keep_listing_ids');
        if (is_string($kept)) {
            $kept = json_decode($kept, true);
        }

        return is_array($kept) ? array_values(array_filter($kept, 'is_string')) : [];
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
            // «بالتجربة المجانية ما في شارة» (Figma 1:13317): the badge comes with a package, not the trial.
            'includes_verified_badge' => $origin !== Subscription::ORIGIN_TRIAL && $version->includes_verified_badge,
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
        if (in_array($event, self::ENTITLEMENT_EVENTS, true)) {
            $organizationId = $subscription->organization_id;
            DB::afterCommit(fn () => $this->entitlementChanged($organizationId));
        }
    }

    /**
     * Tells the modules that follow the office's package, once the change is
     * committed. The package change already stands, so a failing participant
     * is reported and left to the scheduled run.
     */
    private function entitlementChanged(string $organizationId): void
    {
        foreach (app()->tagged('inside.organization_entitlement_participants') as $participant) {
            if (! $participant instanceof OrganizationEntitlementParticipant) {
                continue;
            }
            try {
                $participant->organizationEntitlementChanged($organizationId);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
