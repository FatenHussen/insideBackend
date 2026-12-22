<?php

namespace Modules\Payments\Tests\Feature;

use Illuminate\Testing\TestResponse;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Payments\Tests\Support\FakePaymentGateway;
use Modules\Settings\Infrastructure\Persistence\Models\ExchangeRate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Payments test setup: the D2 gate open, Sham Cash wired to the fake gateway,
 * a USD→SYP rate, and helpers to post signed gateway callbacks.
 */
trait PaymentTestHelpers
{
    protected function openPayments(bool $withFakeGateway = true): void
    {
        config(['inside.features.payments' => true]);
        if ($withFakeGateway) {
            config([
                'payments.drivers.fake' => FakePaymentGateway::class,
                'payments.methods.sham_cash.driver' => 'fake',
            ]);
        }
        FakePaymentGateway::$statuses = [];
    }

    protected function usdRate(string $rate = '13000'): void
    {
        ExchangeRate::query()->create([
            'base_currency' => 'USD', 'quote_currency' => 'SYP', 'rate' => $rate,
            'effective_at' => now()->subDay(), 'created_by' => StaffUser::factory()->create()->id, 'reason' => 'Daily rate',
        ]);
    }

    /** @return TestResponse<Response> */
    protected function gatewayCallback(Payment $payment, string $status, ?string $amount = null, string $currency = 'SYP'): TestResponse
    {
        $reference = (string) $payment->gateway_reference;
        $amount ??= (string) $payment->amount_gateway;
        $this->withoutToken();

        return $this->postJson('/api/v1/payments/callbacks/sham_cash', [
            'reference' => $reference, 'status' => $status, 'amount' => $amount, 'currency' => $currency,
            'signature' => FakePaymentGateway::sign($reference, $status, $amount),
        ]);
    }
}
