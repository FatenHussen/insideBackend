<?php

namespace Modules\Search\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A display aid for the listing page: the price shown approximately in the
 * other currency the app supports, from the exchange rate in force.
 *
 * Nothing is stored or compared in the converted currency; search still
 * filters within the listing's own currency (GAP-011). Settings owns the
 * rate history, and the module registry declares no Search → Settings
 * dependency, so the append-only `exchange_rates` table is read directly
 * here instead of through Settings' classes.
 *
 * @phpstan-type Rate array{base_currency: string, quote_currency: string, rate: string, effective_at: string}
 * @phpstan-type Approximation array{amount: string, currency: string, rate: string, base_currency: string, quote_currency: string, effective_at: string, is_approximate: true}
 */
final class PriceApproximation
{
    /** @var array<string, string> Each supported currency and the one its price is approximated in. */
    public const COUNTERPARTS = ['USD' => 'SYP', 'SYP' => 'USD'];

    private const SCALE = 10;

    /**
     * The newest rate in force between the two currencies in either
     * direction, or null when none has taken effect yet.
     *
     * @return Rate|null
     */
    public function rateBetween(string $from, string $to, ?CarbonImmutable $at = null): ?array
    {
        $row = DB::table('exchange_rates')
            ->where(fn (Builder $pair) => $pair
                ->where(fn (Builder $direct) => $direct->where('base_currency', $from)->where('quote_currency', $to))
                ->orWhere(fn (Builder $inverse) => $inverse->where('base_currency', $to)->where('quote_currency', $from)))
            ->where('effective_at', '<=', $at ?? CarbonImmutable::now())
            ->orderByDesc('effective_at')->orderBy('id')
            ->first(['base_currency', 'quote_currency', 'rate', 'effective_at']);

        if ($row === null) {
            return null;
        }

        // SQLite hands decimals back as floats; normalise to the stored scale.
        $rate = is_float($row->rate) ? sprintf('%.'.self::SCALE.'F', $row->rate) : (string) $row->rate;

        return [
            'base_currency' => (string) $row->base_currency,
            'quote_currency' => (string) $row->quote_currency,
            'rate' => bcadd($rate, '0', self::SCALE),
            'effective_at' => CarbonImmutable::parse((string) $row->effective_at)->toISOString(),
        ];
    }

    /**
     * Converts with the given rate, multiplying along its direction and
     * dividing against it, rounded half up to whole currency units.
     *
     * @param  numeric-string  $amount
     * @param  Rate  $rate
     * @return Approximation|null
     */
    public function approximate(string $amount, string $from, string $to, array $rate): ?array
    {
        if (bccomp($rate['rate'], '0', self::SCALE) <= 0 || bccomp($amount, '0', self::SCALE) < 0) {
            return null;
        }

        $converted = $rate['base_currency'] === $from
            ? bcmul($amount, $rate['rate'], self::SCALE)
            : bcdiv($amount, $rate['rate'], self::SCALE);

        return [
            'amount' => bcadd($converted, '0.5', 0),
            'currency' => $to,
            'rate' => $rate['rate'],
            'base_currency' => $rate['base_currency'],
            'quote_currency' => $rate['quote_currency'],
            'effective_at' => $rate['effective_at'],
            'is_approximate' => true,
        ];
    }
}
