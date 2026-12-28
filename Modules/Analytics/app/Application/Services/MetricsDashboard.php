<?php

namespace Modules\Analytics\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Analytics\Infrastructure\Persistence\Models\AnalyticsEvent;

/**
 * FR-ADM-10 indicators. Every figure is computed from captured business
 * events or owning-module records; nothing is estimated or invented, and an
 * empty period reports zero. Measurement starts at the launch date (AC-1):
 * a requested period is clipped so pre-launch activity is never counted.
 *
 * Money is summed per currency and never converted (GAP-011).
 *
 * D2 payment and D3 investment indicators join the report only while their
 * phase gate is open, so a D1 report keeps its exact set of keys.
 *
 * @phpstan-type Period array{from: CarbonImmutable, to: CarbonImmutable}
 */
final class MetricsDashboard
{
    /** FR-ADM-10 AC-1 programme targets. */
    public const TARGET_GENUINE_REQUESTS = 1000;

    public const TARGET_SUBSCRIBED_OFFICES = 50;

    /** @return array<string, mixed> */
    public function report(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $launch = $this->launchDate();
        $from = $launch !== null && $from->lessThan($launch) ? $launch : $from;
        $length = max(1, $to->getTimestamp() - $from->getTimestamp());
        $previous = ['from' => $from->subSeconds($length), 'to' => $from];
        if ($launch !== null && $previous['from']->lessThan($launch)) {
            $previous['from'] = $launch;
        }

        $current = $this->metrics(['from' => $from, 'to' => $to]);
        $before = $previous['from']->lessThan($previous['to']) ? $this->metrics($previous) : null;

        return [
            'period' => ['from' => $from->toISOString(), 'to' => $to->toISOString()],
            'previous_period' => $before === null ? null : ['from' => $previous['from']->toISOString(), 'to' => $previous['to']->toISOString()],
            'launch_at' => $launch?->toISOString(),
            'targets' => $this->targets($to),
            'metrics' => $current,
            'previous_metrics' => $before,
        ];
    }

    /**
     * @param  Period  $period
     * @return array<string, mixed>
     */
    private function metrics(array $period): array
    {
        $firstOffer = $this->dimensionAverage('request.first_offer_sent', 'seconds_since_acceptance', $period);

        $metrics = [
            'genuine_requests' => $this->eventCount('request.accepted', $period),
            'requests_submitted' => $this->eventCount('request.submitted', $period),
            'listings_published' => $this->eventCount('listing.published', $period),
            'office_contact_clicks' => $this->eventCount('listing.contact_clicked', $period),
            'inquiries' => $this->eventCount('inquiry.created', $period),
            'deals' => $this->eventCount('deal.recorded', $period),
            'commissions_collected' => $this->commissionsCollected($period),
            'offices_verified' => $this->inPeriod(DB::table('organizations')->where('verification_status', 'verified'), 'verified_at', $period)->count(),
            'trials_started' => $this->inPeriod(DB::table('subscriptions')->where('origin', 'trial'), 'starts_at', $period)->count(),
            'subscriptions_activated' => $this->inPeriod(DB::table('subscriptions')->where('origin', '!=', 'trial'), 'activated_at', $period)->count(),
            'trial_conversions' => $this->trialConversions($period),
            'average_review_seconds' => $this->averageReviewSeconds($period),
            'average_office_review_seconds' => $this->averageOfficeReviewSeconds($period),
            'average_first_offer_seconds' => $firstOffer,
            'service_requests' => $this->eventCount('service_request.created', $period),
        ];
        if ((bool) config('inside.features.payments')) {
            $metrics += $this->paymentMetrics($period);
        }
        if ((bool) config('inside.features.investments')) {
            $metrics += $this->investmentMetrics($period);
        }

        return $metrics;
    }

    /**
     * FR-ADM-13 (D2): payments the gateway confirmed in the period, the money
     * actually collected per gateway currency, and what was bought.
     *
     * @param  Period  $period
     * @return array{payments_succeeded: int, payments_collected: array<string, string>, payments_by_purpose: array<string, int>}
     */
    private function paymentMetrics(array $period): array
    {
        $succeeded = $this->inPeriod(DB::table('payments')->where('status', 'succeeded'), 'paid_at', $period)
            ->get(['amount_gateway', 'gateway_currency', 'purpose']);

        $collected = [];
        $byPurpose = [];
        foreach ($succeeded as $payment) {
            $currency = (string) $payment->gateway_currency;
            $collected[$currency] = bcadd($collected[$currency] ?? '0', (string) $payment->amount_gateway, 2);
            $purpose = (string) $payment->purpose;
            $byPurpose[$purpose] = ($byPurpose[$purpose] ?? 0) + 1;
        }
        ksort($byPurpose);

        return [
            'payments_succeeded' => $succeeded->count(),
            'payments_collected' => $collected,
            'payments_by_purpose' => $byPurpose,
        ];
    }

    /**
     * FR-ADM-14 (D3): projects and opportunities published in the period and
     * the interest registered on opportunities.
     *
     * @param  Period  $period
     * @return array{investment_projects_published: int, investment_opportunities_published: int, investment_interests: int}
     */
    private function investmentMetrics(array $period): array
    {
        return [
            'investment_projects_published' => $this->inPeriod(DB::table('investment_projects')->whereNotNull('published_at'), 'published_at', $period)->count(),
            'investment_opportunities_published' => $this->inPeriod(DB::table('investment_opportunities')->whereNotNull('published_at'), 'published_at', $period)->count(),
            'investment_interests' => $this->inPeriod(DB::table('investment_interests'), 'created_at', $period)->count(),
        ];
    }

    /** @return array<string, array{target: int, achieved: int}> */
    private function targets(CarbonImmutable $to): array
    {
        $launch = $this->launchDate();
        $since = $launch ?? CarbonImmutable::createFromTimestamp(0);

        return [
            'genuine_requests' => [
                'target' => self::TARGET_GENUINE_REQUESTS,
                'achieved' => $this->eventCount('request.accepted', ['from' => $since, 'to' => $to]),
            ],
            // Offices currently holding an active non-trial subscription.
            'subscribed_offices' => [
                'target' => self::TARGET_SUBSCRIBED_OFFICES,
                'achieved' => DB::table('subscriptions')->where('origin', '!=', 'trial')->where('status', 'active')
                    ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', $to))
                    ->distinct()->count('organization_id'),
            ],
        ];
    }

    /** @param Period $period */
    private function eventCount(string $type, array $period): int
    {
        return AnalyticsEvent::query()->where('event_type', $type)
            ->where('occurred_at', '>=', $period['from'])->where('occurred_at', '<', $period['to'])->count();
    }

    /** @param Period $period */
    private function dimensionAverage(string $type, string $dimension, array $period): ?int
    {
        $values = AnalyticsEvent::query()->where('event_type', $type)
            ->where('occurred_at', '>=', $period['from'])->where('occurred_at', '<', $period['to'])
            ->get()->map(fn (AnalyticsEvent $event): mixed => $event->dimensions[$dimension] ?? null)
            ->filter(fn (mixed $value): bool => is_numeric($value));

        return $values->isEmpty() ? null : (int) round($values->avg());
    }

    /** @param Period $period */
    private function averageReviewSeconds(array $period): ?int
    {
        $average = DB::table('moderation_review_tasks')->where('status', 'decided')
            ->where('decided_at', '>=', $period['from'])->where('decided_at', '<', $period['to'])->avg('review_seconds');

        return $average === null ? null : (int) round((float) $average);
    }

    /**
     * FR-ADM-01 AC-3 for the office queue: submission to decision of the
     * requests decided in the period. Offices are few, so the difference is
     * taken here rather than in dialect-specific SQL.
     *
     * @param  Period  $period
     */
    private function averageOfficeReviewSeconds(array $period): ?int
    {
        $seconds = DB::table('organization_verification_requests')->where('status', '!=', 'pending')
            ->whereNotNull('decided_at')->where('decided_at', '>=', $period['from'])->where('decided_at', '<', $period['to'])
            ->get(['submitted_at', 'decided_at'])
            ->map(fn (object $row): int => max(0, CarbonImmutable::parse($row->decided_at)->getTimestamp() - CarbonImmutable::parse($row->submitted_at)->getTimestamp()));

        return $seconds->isEmpty() ? null : (int) round($seconds->avg());
    }

    /**
     * @param  Period  $period
     * @return array<string, string>
     */
    private function commissionsCollected(array $period): array
    {
        $totals = [];
        /**
         * The collection date has no time: a day is counted where its midnight
         * falls, so a period ending at midnight leaves that day to the next one.
         */
        // Every collected instalment that is not reversed, in the commission currency.
        DB::table('brokerage_commission_collections as collection')
            ->join('brokerage_commissions as commission', 'commission.id', '=', 'collection.commission_id')
            ->whereNull('collection.reversed_at')
            ->where('collection.collected_on', '>=', $this->firstMidnightFrom($period['from'])->toDateString())
            ->where('collection.collected_on', '<', $this->firstMidnightFrom($period['to'])->toDateString())
            ->get(['collection.amount', 'commission.currency'])
            ->each(function (object $row) use (&$totals): void {
                $currency = (string) $row->currency;
                $totals[$currency] = bcadd($totals[$currency] ?? '0', (string) $row->amount, 4);
            });

        return $totals;
    }

    /**
     * Offices whose trial was followed by a non-trial subscription activated in the period.
     *
     * @param  Period  $period
     */
    private function trialConversions(array $period): int
    {
        return DB::table('subscriptions as paid')->where('paid.origin', '!=', 'trial')
            ->where('paid.activated_at', '>=', $period['from'])->where('paid.activated_at', '<', $period['to'])
            ->whereExists(fn ($query) => $query->from('subscriptions as trial')->whereColumn('trial.organization_id', 'paid.organization_id')
                ->where('trial.origin', 'trial')->whereColumn('trial.created_at', '<', 'paid.created_at'))
            ->distinct()->count('paid.organization_id');
    }

    /**
     * Restricts a query to the half-open period [from, to), as event counts
     * are, so a record on the boundary belongs to exactly one period.
     *
     * @param  Period  $period
     */
    private function inPeriod(Builder $query, string $column, array $period): Builder
    {
        return $query->where($column, '>=', $period['from'])->where($column, '<', $period['to']);
    }

    private function firstMidnightFrom(CarbonImmutable $moment): CarbonImmutable
    {
        $midnight = $moment->startOfDay();

        return $midnight->equalTo($moment) ? $midnight : $midnight->addDay();
    }

    private function launchDate(): ?CarbonImmutable
    {
        $launch = config('inside.launch_at');

        return is_string($launch) && $launch !== '' ? CarbonImmutable::parse($launch) : null;
    }
}
