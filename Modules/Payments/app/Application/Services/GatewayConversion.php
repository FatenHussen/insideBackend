<?php

namespace Modules\Payments\Application\Services;

use Carbon\CarbonImmutable;
use Modules\Payments\Domain\Exceptions\PaymentException;
use Modules\Settings\Application\Services\ExchangeRateLookup;

/**
 * BR-31: a price fixed in USD is collected in the gateway currency at the
 * newest administration rate in force, rounded half up to whole units of the
 * gateway currency. A price already in the gateway currency is taken as is.
 */
final class GatewayConversion
{
    public function __construct(private ExchangeRateLookup $rates) {}

    /**
     * @return array{amount: string, currency: string, rate: string, rate_effective_at: CarbonImmutable|null}
     *
     * @throws PaymentException
     */
    public function convert(string $amount, string $currency, ?CarbonImmutable $at = null): array
    {
        $currency = mb_strtoupper($currency);
        $gateway = (string) config('payments.gateway_currency', 'SYP');
        if ($currency === $gateway) {
            return ['amount' => bcadd($amount, '0.5', 0).'.00', 'currency' => $gateway, 'rate' => '1', 'rate_effective_at' => null];
        }

        $rate = $this->rates->latestBetween($currency, $gateway, $at);
        $value = $rate === null ? '0' : (string) $rate->rate;
        if ($rate === null || bccomp($value, '0', 10) <= 0) {
            throw PaymentException::exchangeRateMissing($currency, $gateway);
        }

        $direct = $rate->base_currency === $currency;
        $multiplier = $direct ? $value : bcdiv('1', $value, 10);
        $converted = bcmul($amount, $multiplier, 6);

        return [
            'amount' => bcadd($converted, '0.5', 0).'.00',
            'currency' => $gateway,
            'rate' => $multiplier,
            'rate_effective_at' => $rate->effective_at,
        ];
    }
}
