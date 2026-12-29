<?php

namespace Modules\Subscriptions\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Settings\Application\Services\ExchangeRateLookup;
use Modules\Subscriptions\Domain\Exceptions\SubscriptionException;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionEvent;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionScheduledChange;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionSpecialDiscount;

/**
 * D2 package changes (BR-30/UC-26), gated by `inside.features.subscription_changes`.
 *
 * The quote follows the approved package screen:
 * - upgrade: (new price − current price) × remaining days ÷ period days, rounded
 *   half up to 2 decimals, applied immediately;
 * - renewal of the same package, or a new subscription: the package price,
 *   less the office's redeemable special discount on that version;
 * - downgrade: no charge now; it takes effect at the next renewal, so paying
 *   for the package of a pending downgrade is that renewal.
 *
 * The gateway figure multiplies the amount due by the newest USD→SYP rate in
 * force, rounded half up to whole pounds. Prices are never compared across
 * currencies, and discounts never apply to upgrades (GAP-011 engineering
 * defaults, the same ones the checkout charges). Nothing here charges: the
 * payment step is the external gateway's.
 */
final class SubscriptionChanges
{
    public const KIND_NEW = 'new';

    public const KIND_RENEWAL = 'renewal';

    public const KIND_UPGRADE = 'upgrade';

    public const KIND_DOWNGRADE = 'downgrade';

    /** Currency the payment gateway settles in. */
    private const GATEWAY_CURRENCY = 'SYP';

    public function __construct(private SubscriptionLifecycle $lifecycle, private ExchangeRateLookup $rates) {}

    /**
     * A published version of an active package, the only thing an office can move to.
     *
     * @throws SubscriptionException
     */
    public function offeredVersion(string $versionId): SubscriptionPackageVersion
    {
        $version = SubscriptionPackageVersion::query()
            ->whereKey($versionId)
            ->where('status', SubscriptionPackageVersion::STATUS_PUBLISHED)
            ->whereHas('package', fn ($package) => $package->where('is_active', true))
            ->first();

        return $version ?? throw SubscriptionException::packageVersionNotPublished();
    }

    /**
     * @return array{
     *     kind: string,
     *     current: array<string, mixed>|null,
     *     target: array<string, mixed>,
     *     remaining_days: int|null,
     *     period_days: int|null,
     *     amount: array{amount: string, currency: string}|null,
     *     discount: array{special_discount_id: string, discount_type: string, percentage: string|null, amount: array{amount: string, currency: string}, valid_until: string, max_uses: int, uses_remaining: int}|null,
     *     gateway_amount: array{amount: string, currency: string, rate: string, rate_effective_at: string|null}|null,
     *     effective_at: string|null,
     *     listing_limit_after: int,
     *     payment_required: bool
     * }
     *
     * @throws SubscriptionException
     */
    public function quote(Organization $organization, SubscriptionPackageVersion $target, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $current = $this->lifecycle->entitledSubscriptionFor($organization->id, $now);
        $targetPrice = $this->decimal((string) $target->price_amount);
        $currency = (string) $target->price_currency;

        $remainingDays = null;
        $periodDays = null;
        $amount = null;
        $effectiveAt = $now;

        if (! $current instanceof Subscription) {
            $kind = self::KIND_NEW;
            $amount = $targetPrice;
        } else {
            $remainingDays = $this->remainingDays($current, $now);
            $periodDays = $this->periodDays($current);
            $kind = $this->kindOf($current, $target);
            if ($kind === self::KIND_DOWNGRADE && $this->isPendingDowngradeTarget($current, $target)) {
                $kind = self::KIND_RENEWAL;
            }

            if ($kind === self::KIND_RENEWAL) {
                $amount = $targetPrice;
                $effectiveAt = $current->ends_at ?? $now;
            } elseif ($kind === self::KIND_UPGRADE) {
                $difference = bcsub($targetPrice, $this->currentPrice($current), 6);
                $exact = $periodDays > 0 ? bcdiv(bcmul($difference, (string) min($remainingDays, $periodDays), 6), (string) $periodDays, 6) : '0';
                $amount = bcadd($exact, '0.005', 2);
            } else {
                $effectiveAt = $current->ends_at ?? $now;
            }
        }

        $discount = null;
        if (in_array($kind, [self::KIND_NEW, self::KIND_RENEWAL], true) && $amount !== null) {
            $offer = SubscriptionSpecialDiscount::redeemableFor($organization->id, $target, $now);
            if ($offer instanceof SubscriptionSpecialDiscount) {
                $off = $offer->amountOff(bcadd($amount, '0', 4));
                $amount = bcsub($amount, $off, 4);
                $discount = [
                    'special_discount_id' => $offer->id,
                    'discount_type' => $offer->discount_type,
                    'percentage' => $offer->percentage === null ? null : (string) $offer->percentage,
                    'amount' => ['amount' => bcadd($off, '0.005', 2), 'currency' => $currency],
                    'valid_until' => $offer->valid_until->toISOString(),
                    /** «مرة وحدة» on the payment summary (Figma 1:15910). */
                    'max_uses' => $offer->max_uses,
                    'uses_remaining' => max(0, $offer->max_uses - $offer->used_count),
                ];
            }
        }

        return [
            'kind' => $kind,
            'current' => $current === null ? null : $this->summary($current),
            'target' => [
                'package_version_id' => $target->id,
                'package_id' => $target->package_id,
                'name_ar' => $target->name_ar,
                'name_en' => $target->name_en,
                'price' => ['amount' => bcadd($targetPrice, '0', 2), 'currency' => $currency],
                'duration_days' => $target->duration_days,
                'listing_limit' => $target->listing_limit,
            ],
            'remaining_days' => $remainingDays,
            'period_days' => $periodDays,
            'amount' => $amount === null ? null : ['amount' => bcadd($amount, '0.005', 2), 'currency' => $currency],
            'discount' => $discount,
            'gateway_amount' => $amount === null ? null : $this->gatewayAmount($amount, $currency, $now),
            'effective_at' => $effectiveAt->toISOString(),
            'listing_limit_after' => $target->listing_limit,
            'payment_required' => $amount !== null && bccomp($amount, '0', 2) > 0,
        ];
    }

    /**
     * Schedule a downgrade for the next renewal. A newer request replaces the
     * pending one, so the office always has at most one. The office may name
     * the listings that stay visible when it applies (Figma 1:15335).
     *
     * @param  list<string>|null  $keepListingIds  Already checked against the office and the new limit.
     *
     * @throws SubscriptionException
     */
    public function scheduleDowngrade(Organization $organization, SubscriptionPackageVersion $target, User $requester, ?CarbonImmutable $now = null, ?array $keepListingIds = null): SubscriptionScheduledChange
    {
        $now ??= CarbonImmutable::now();
        $current = $this->lifecycle->entitledSubscriptionFor($organization->id, $now)
            ?? throw SubscriptionException::subscriptionNotActive();

        if ($this->kindOf($current, $target) !== self::KIND_DOWNGRADE) {
            throw SubscriptionException::packageChangeNotDowngrade();
        }

        return DB::transaction(function () use ($current, $target, $requester, $now, $keepListingIds): SubscriptionScheduledChange {
            $locked = Subscription::query()->whereKey($current->getKey())->lockForUpdate()->firstOrFail();

            $replaced = $this->pendingChangeQuery($locked->id)->get();
            foreach ($replaced as $previous) {
                $previous->forceFill(['status' => SubscriptionScheduledChange::STATUS_CANCELLED, 'cancelled_at' => $now])->save();
            }

            $change = new SubscriptionScheduledChange;
            $change->forceFill([
                'id' => (string) Str::uuid(),
                'subscription_id' => $locked->id,
                'target_package_version_id' => $target->id,
                'status' => SubscriptionScheduledChange::STATUS_PENDING,
                'effective_at' => $locked->ends_at ?? $now,
                'requested_by' => $requester->id,
                'keep_listing_ids' => $keepListingIds,
            ])->save();

            $this->recordEvent($locked, 'subscription.downgrade_scheduled', [
                'target_package_version_id' => $target->id,
                'effective_at' => $change->effective_at->toISOString(),
                'replaced' => $replaced->pluck('id')->all(),
            ], $requester, $now);

            return $change;
        });
    }

    /**
     * Cancel the pending downgrade of the office's entitled subscription.
     *
     * @throws SubscriptionException
     */
    public function cancelScheduledChange(Organization $organization, User $requester, ?CarbonImmutable $now = null): SubscriptionScheduledChange
    {
        $now ??= CarbonImmutable::now();
        $current = $this->lifecycle->entitledSubscriptionFor($organization->id, $now)
            ?? throw SubscriptionException::scheduledChangeNotFound();

        return $this->cancelPendingChangeOf((string) $current->getKey(), $requester, $now);
    }

    /**
     * Staff cancel the pending downgrade of a given subscription, for example
     * when the office asks the team instead of using the app.
     *
     * @throws SubscriptionException
     */
    public function cancelScheduledChangeAsStaff(Subscription $subscription, StaffUser $staff, ?CarbonImmutable $now = null): SubscriptionScheduledChange
    {
        return $this->cancelPendingChangeOf($subscription->id, $staff, $now ?? CarbonImmutable::now());
    }

    /** @throws SubscriptionException */
    private function cancelPendingChangeOf(string $subscriptionId, User|StaffUser $actor, CarbonImmutable $now): SubscriptionScheduledChange
    {
        return DB::transaction(function () use ($subscriptionId, $actor, $now): SubscriptionScheduledChange {
            $locked = Subscription::query()->whereKey($subscriptionId)->lockForUpdate()->firstOrFail();
            $change = $this->pendingChangeQuery($locked->id)->first() ?? throw SubscriptionException::scheduledChangeNotFound();

            $change->forceFill(['status' => SubscriptionScheduledChange::STATUS_CANCELLED, 'cancelled_at' => $now])->save();
            $this->recordEvent($locked, 'subscription.downgrade_cancelled', ['scheduled_change_id' => $change->id], $actor, $now);

            return $change;
        });
    }

    /**
     * BR-30: a pending downgrade takes effect at renewal, so paying for that
     * package is the renewal (which applies the downgrade), not a refusal.
     */
    private function isPendingDowngradeTarget(Subscription $current, SubscriptionPackageVersion $target): bool
    {
        $pending = $this->pendingChangeQuery($current->id)->first();

        return $pending instanceof SubscriptionScheduledChange
            && SubscriptionPackageVersion::query()->whereKey($pending->target_package_version_id)->value('package_id') === $target->package_id;
    }

    /**
     * Renewal when the target is the same package; otherwise the price decides
     * the direction. An equal price is not an upgrade, so it waits for renewal.
     *
     * @throws SubscriptionException
     */
    private function kindOf(Subscription $current, SubscriptionPackageVersion $target): string
    {
        if ($this->snapshot($current, 'package_id') === $target->package_id) {
            return self::KIND_RENEWAL;
        }

        if ($this->snapshot($current, 'price_currency') !== $target->price_currency) {
            throw SubscriptionException::packageCurrencyMismatch();
        }

        return bccomp($this->decimal((string) $target->price_amount), $this->currentPrice($current), 6) > 0
            ? self::KIND_UPGRADE
            : self::KIND_DOWNGRADE;
    }

    /** @return array<string, mixed> */
    private function summary(Subscription $current): array
    {
        return [
            'subscription_id' => $current->id,
            'package_version_id' => $current->package_version_id,
            'package_id' => $this->snapshot($current, 'package_id'),
            'name_ar' => $this->snapshot($current, 'name_ar'),
            'name_en' => $this->snapshot($current, 'name_en'),
            'price' => ['amount' => bcadd($this->currentPrice($current), '0', 2), 'currency' => $this->snapshot($current, 'price_currency')],
            'origin' => $current->origin,
            'ends_at' => $current->ends_at?->toISOString(),
        ];
    }

    /** The price frozen on the subscription, which is what the office pays per period. */
    private function currentPrice(Subscription $current): string
    {
        return $this->decimal((string) ($this->snapshot($current, 'price_amount') ?? '0'));
    }

    /** Whole days left in the period, rounded up, never negative. */
    private function remainingDays(Subscription $current, CarbonImmutable $now): int
    {
        if ($current->ends_at === null || $current->ends_at->lessThanOrEqualTo($now)) {
            return 0;
        }

        return (int) ceil($now->diffInSeconds($current->ends_at) / 86400);
    }

    /** The package term the price covers, or the period's own length without one. */
    private function periodDays(Subscription $current): int
    {
        $duration = $this->snapshot($current, 'duration_days');
        if (is_numeric($duration) && (int) $duration > 0) {
            return (int) $duration;
        }
        if ($current->starts_at !== null && $current->ends_at !== null) {
            return max(1, (int) ceil($current->starts_at->diffInSeconds($current->ends_at) / 86400));
        }

        return 0;
    }

    /** @return array{amount: string, currency: string, rate: string, rate_effective_at: string|null}|null */
    private function gatewayAmount(string $amount, string $currency, CarbonImmutable $now): ?array
    {
        $currency = mb_strtoupper($currency);
        if ($currency === self::GATEWAY_CURRENCY) {
            return ['amount' => bcadd($amount, '0.5', 0), 'currency' => self::GATEWAY_CURRENCY, 'rate' => '1', 'rate_effective_at' => null];
        }

        $rate = $this->rates->latestBetween($currency, self::GATEWAY_CURRENCY, $now);
        if ($rate === null) {
            return null;
        }

        $value = $this->decimal((string) $rate->rate);
        $converted = $rate->base_currency === $currency
            ? bcmul($amount, $value, 6)
            : (bccomp($value, '0', 10) > 0 ? bcdiv($amount, $value, 6) : null);
        if ($converted === null) {
            return null;
        }

        return [
            'amount' => bcadd($converted, '0.5', 0),
            'currency' => self::GATEWAY_CURRENCY,
            'rate' => $rate->base_currency === $currency ? rtrim(rtrim($value, '0'), '.') : rtrim(rtrim(bcdiv('1', $value, 6), '0'), '.'),
            'rate_effective_at' => $rate->effective_at->toISOString(),
        ];
    }

    /** @return Builder<SubscriptionScheduledChange> */
    private function pendingChangeQuery(string $subscriptionId): Builder
    {
        return SubscriptionScheduledChange::query()
            ->where('subscription_id', $subscriptionId)
            ->where('status', SubscriptionScheduledChange::STATUS_PENDING)
            ->latest('created_at');
    }

    private function snapshot(Subscription $subscription, string $key): mixed
    {
        return $subscription->package_snapshot[$key] ?? $subscription->packageVersion?->getAttribute($key);
    }

    /** A plain decimal string bcmath accepts. */
    private function decimal(string $value): string
    {
        return is_numeric($value) ? $value : '0';
    }

    /** @param  array<string, mixed>  $metadata */
    private function recordEvent(Subscription $subscription, string $event, array $metadata, User|StaffUser $actor, CarbonImmutable $now): void
    {
        SubscriptionEvent::query()->create([
            'subscription_id' => $subscription->id,
            'event' => $event,
            'metadata' => $metadata,
            'actor_type' => $actor instanceof StaffUser ? 'staff' : 'customer',
            'actor_id' => $actor->id,
            'occurred_at' => $now,
        ]);
    }
}
