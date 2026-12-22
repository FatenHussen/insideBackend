<?php

namespace Modules\Subscriptions\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;

/**
 * UC-28 step 2 and ر1: when a promoted placement can start. A window fits
 * when the target holds no other promotion in that placement for those dates
 * and, if the administration capped the placement, fewer promotions than the
 * cap run at every moment of the window. Manual (FR-ADM-07) and paid
 * promotions share the placement, so both count.
 *
 * Room only frees up when a running promotion ends, so the earliest fitting
 * start is either the requested one or one of those end times.
 */
final class PromotionSchedule
{
    /** How far ahead the nearest free start is searched. */
    public const HORIZON_DAYS = 365;

    public function fits(string $placement, string $targetType, string $targetId, CarbonImmutable $startsAt, int $days, ?int $capacity): bool
    {
        return $this->fitsAmong($this->running($placement, $startsAt), $targetType, $targetId, $startsAt, $startsAt->addDays($days), $capacity);
    }

    /** The first start at or after $desired that fits, or null when none fits within the horizon. */
    public function earliestStart(string $placement, string $targetType, string $targetId, CarbonImmutable $desired, int $days, ?int $capacity): ?CarbonImmutable
    {
        $promotions = $this->running($placement, $desired);
        $horizon = $desired->addDays(self::HORIZON_DAYS);

        $candidates = $promotions->map(fn (SubscriptionPromotion $promotion): CarbonImmutable => $promotion->ends_at)
            ->filter(fn (CarbonImmutable $end): bool => $end->greaterThan($desired) && $end->lessThanOrEqualTo($horizon))
            ->sortBy(fn (CarbonImmutable $end): int => $end->getTimestamp())
            ->values()
            ->prepend($desired);

        foreach ($candidates as $start) {
            if ($this->fitsAmong($promotions, $targetType, $targetId, $start, $start->addDays($days), $capacity)) {
                return $start;
            }
        }

        return null;
    }

    /** @return Collection<int, SubscriptionPromotion> */
    private function running(string $placement, CarbonImmutable $from): Collection
    {
        return SubscriptionPromotion::query()
            ->where('placement', $placement)
            ->whereNull('cancelled_at')
            ->where('ends_at', '>', $from)
            ->get()
            ->toBase();
    }

    /** @param Collection<int, SubscriptionPromotion> $promotions */
    private function fitsAmong(Collection $promotions, string $targetType, string $targetId, CarbonImmutable $start, CarbonImmutable $end, ?int $capacity): bool
    {
        $overlapping = $promotions->filter(fn (SubscriptionPromotion $promotion): bool => $promotion->starts_at->lessThan($end) && $promotion->ends_at->greaterThan($start));

        $targetTaken = $overlapping->contains(fn (SubscriptionPromotion $promotion): bool => $promotion->target_type === $targetType && $promotion->target_id === $targetId);
        if ($targetTaken) {
            return false;
        }
        if ($capacity === null) {
            return true;
        }

        // The busiest moment of the window is its start or a later promotion start inside it.
        $moments = $overlapping->map(fn (SubscriptionPromotion $promotion): CarbonImmutable => $promotion->starts_at)
            ->filter(fn (CarbonImmutable $moment): bool => $moment->greaterThan($start))
            ->push($start);

        foreach ($moments as $moment) {
            $concurrent = $overlapping->filter(fn (SubscriptionPromotion $promotion): bool => $promotion->starts_at->lessThanOrEqualTo($moment) && $promotion->ends_at->greaterThan($moment))->count();
            if ($concurrent >= $capacity) {
                return false;
            }
        }

        return true;
    }
}
