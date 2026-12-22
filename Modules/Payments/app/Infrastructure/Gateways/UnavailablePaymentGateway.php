<?php

namespace Modules\Payments\Infrastructure\Gateways;

use Illuminate\Http\Request;
use Modules\Payments\Domain\Contracts\PaymentGateway;
use Modules\Payments\Domain\Exceptions\PaymentException;
use Modules\Payments\Domain\GatewayCheckout;
use Modules\Payments\Domain\GatewayReport;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;

/**
 * The default for every method until the provider supplies its official API
 * document and sandbox (GAP-012): it never opens a checkout and never accepts
 * a callback, so no money is taken and nothing is activated.
 */
final class UnavailablePaymentGateway implements PaymentGateway
{
    public function __construct(private string $method) {}

    public function isAvailable(): bool
    {
        return false;
    }

    public function createCheckout(Payment $payment, ?string $returnUrl): GatewayCheckout
    {
        throw PaymentException::gatewayUnavailable($this->method);
    }

    public function parseCallback(Request $request): GatewayReport
    {
        throw PaymentException::invalidCallback();
    }

    public function fetchStatus(Payment $payment): GatewayReport
    {
        throw PaymentException::gatewayUnavailable($this->method);
    }
}
