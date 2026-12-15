<?php

namespace Modules\Settings\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Modules\Settings\Infrastructure\Persistence\Models\ExchangeRate;

/**
 * Read side of the exchange-rate history. Rates are appended, never edited, so
 * the rate in force at a moment is the newest one whose effective_at has been
 * reached; a rate scheduled for later is not yet current.
 *
 * Display only: prices stay stored and compared in their own currency
 * (GAP-011), so nothing here converts a stored amount.
 */
final class ExchangeRateLookup
{
    /**
     * The newest rate in force between two currencies, in either direction:
     * a USD→SYP row also answers SYP→USD. Callers check base_currency to tell
     * whether to multiply or divide.
     */
    public function latestBetween(string $from, string $to, ?CarbonImmutable $at = null): ?ExchangeRate
    {
        $from = mb_strtoupper($from);
        $to = mb_strtoupper($to);
        if ($from === $to) {
            return null;
        }

        return ExchangeRate::query()
            ->where(fn (Builder $pair) => $pair
                ->where(fn (Builder $direct) => $direct->where('base_currency', $from)->where('quote_currency', $to))
                ->orWhere(fn (Builder $inverse) => $inverse->where('base_currency', $to)->where('quote_currency', $from)))
            ->where('effective_at', '<=', $at ?? CarbonImmutable::now())
            ->orderByDesc('effective_at')->orderBy('id')
            ->first();
    }

    /**
     * The rate in force for every stored pair, one row per base/quote pair.
     *
     * @return Collection<int, ExchangeRate>
     */
    public function current(?CarbonImmutable $at = null): Collection
    {
        $at ??= CarbonImmutable::now();

        return ExchangeRate::query()
            ->where('effective_at', '<=', $at)
            ->whereNotExists(fn ($newer) => $newer->from('exchange_rates as newer')
                ->whereColumn('newer.base_currency', 'exchange_rates.base_currency')
                ->whereColumn('newer.quote_currency', 'exchange_rates.quote_currency')
                ->whereColumn('newer.effective_at', '>', 'exchange_rates.effective_at')
                ->where('newer.effective_at', '<=', $at))
            ->orderBy('base_currency')->orderBy('quote_currency')
            ->get();
    }
}
