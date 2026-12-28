<?php

namespace Modules\Payments\Infrastructure\Gateways;

use Illuminate\Http\Request;
use Modules\Payments\Application\Services\ManualPaymentAccounts;
use Modules\Payments\Domain\Contracts\ManualPaymentGateway;
use Modules\Payments\Domain\Exceptions\PaymentException;
use Modules\Payments\Domain\GatewayCheckout;
use Modules\Payments\Domain\GatewayReport;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;

/**
 * Sham Cash without an API: the payer scans the administration's QR code,
 * pays the shown amount in the Sham Cash app with the payment reference in the
 * transfer note, then uploads the receipt. Staff confirm or reject it.
 *
 * Offered only once the administration uploaded the method's QR code. There is
 * no payment page, no callback and no status query.
 */
final class ManualTransferGateway implements ManualPaymentGateway
{
    public function __construct(private string $method, private ManualPaymentAccounts $accounts) {}

    public function isAvailable(): bool
    {
        return $this->accounts->hasQr($this->method);
    }

    public function proofWindowMinutes(): int
    {
        return max(10, (int) config('payments.manual_transfer.proof_window_minutes', 1440));
    }

    /** The payer's own payment reference identifies the transfer until staff record the provider's number. */
    public function createCheckout(Payment $payment, ?string $returnUrl): GatewayCheckout
    {
        if (! $this->isAvailable()) {
            throw PaymentException::gatewayUnavailable($this->method);
        }

        return new GatewayCheckout(null, $payment->reference);
    }

    public function parseCallback(Request $request): GatewayReport
    {
        throw PaymentException::invalidCallback();
    }

    public function fetchStatus(Payment $payment): GatewayReport
    {
        throw PaymentException::reviewedManually();
    }
}
