<?php

namespace Modules\Payments\Domain\Contracts;

use Illuminate\Http\Request;
use Modules\Payments\Domain\Exceptions\PaymentException;
use Modules\Payments\Domain\GatewayCheckout;
use Modules\Payments\Domain\GatewayReport;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;

/**
 * One payment provider (Sham Cash, Paymera). The provider's official
 * protocol lives only in its driver: how a checkout is opened, how its
 * callback is authenticated, and how a payment's status is queried. No driver
 * may report a success the provider did not confirm.
 */
interface PaymentGateway
{
    public function isAvailable(): bool;

    /**
     * Open a checkout for the payment's gateway amount and return where to send the payer.
     *
     * @throws PaymentException
     */
    public function createCheckout(Payment $payment, ?string $returnUrl): GatewayCheckout;

    /**
     * Authenticate a callback and read what it reports.
     *
     * @throws PaymentException with PAYMENT_CALLBACK_INVALID when the callback cannot be verified
     */
    public function parseCallback(Request $request): GatewayReport;

    /**
     * Ask the provider for the current status of a payment (UC-49 A1).
     *
     * @throws PaymentException
     */
    public function fetchStatus(Payment $payment): GatewayReport;
}
