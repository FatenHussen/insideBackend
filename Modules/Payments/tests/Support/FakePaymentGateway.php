<?php

namespace Modules\Payments\Tests\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Modules\Payments\Domain\Contracts\PaymentGateway;
use Modules\Payments\Domain\Exceptions\PaymentException;
use Modules\Payments\Domain\GatewayCheckout;
use Modules\Payments\Domain\GatewayReport;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;

/**
 * Test double for a payment provider: checkouts get a fake page, callbacks are
 * signed with an HMAC the tests compute, and status queries answer what the
 * test set in `$statuses`.
 */
final class FakePaymentGateway implements PaymentGateway
{
    public const SECRET = 'fake-gateway-secret';

    /** @var array<string, array{status: string, amount: string|null}> */
    public static array $statuses = [];

    public function __construct(private string $method) {}

    public function isAvailable(): bool
    {
        return true;
    }

    public function createCheckout(Payment $payment, ?string $returnUrl): GatewayCheckout
    {
        return new GatewayCheckout('https://pay.test/'.$this->method.'/'.$payment->reference, 'FAKE-'.$payment->reference, CarbonImmutable::now()->addMinutes(20));
    }

    public function parseCallback(Request $request): GatewayReport
    {
        $data = $request->only(['reference', 'status', 'amount', 'currency', 'signature']);
        $expected = self::sign((string) ($data['reference'] ?? ''), (string) ($data['status'] ?? ''), (string) ($data['amount'] ?? ''));
        if (! is_string($data['signature'] ?? null) || ! hash_equals($expected, $data['signature'])) {
            throw PaymentException::invalidCallback();
        }

        return new GatewayReport((string) $data['reference'], (string) $data['status'], $data['amount'] ?? null, $data['currency'] ?? null,
            array_diff_key($data, ['signature' => true]), $data['status'] === GatewayReport::FAILED ? 'card_declined' : null);
    }

    public function fetchStatus(Payment $payment): GatewayReport
    {
        $known = self::$statuses[(string) $payment->gateway_reference] ?? ['status' => GatewayReport::PENDING, 'amount' => null];

        return new GatewayReport((string) $payment->gateway_reference, $known['status'], $known['amount'], $known['amount'] === null ? null : 'SYP',
            ['reference' => $payment->gateway_reference, 'status' => $known['status'], 'amount' => $known['amount']]);
    }

    public static function sign(string $reference, string $status, string $amount): string
    {
        return hash_hmac('sha256', $reference.'|'.$status.'|'.$amount, self::SECRET);
    }
}
