<?php

namespace Modules\Payments\Infrastructure\Gateways;

use Illuminate\Contracts\Container\Container;
use Modules\Payments\Domain\Contracts\PaymentGateway;
use Modules\Payments\Domain\Exceptions\PaymentException;

/**
 * Resolves the driver configured for each payment method
 * (`payments.methods.<method>.driver` → `payments.drivers.<driver>`). A
 * method without a known driver falls back to the unavailable one.
 */
final class PaymentGateways
{
    /** @var array<string, PaymentGateway> */
    private array $resolved = [];

    public function __construct(private Container $container) {}

    /** @return list<string> */
    public function methods(): array
    {
        return array_keys((array) config('payments.methods', []));
    }

    public function isEnabled(string $method): bool
    {
        return (bool) config('payments.methods.'.$method.'.enabled', false);
    }

    /** @throws PaymentException */
    public function enabled(string $method): PaymentGateway
    {
        if (! in_array($method, $this->methods(), true) || ! $this->isEnabled($method)) {
            throw PaymentException::methodNotEnabled($method);
        }

        return $this->for($method);
    }

    public function for(string $method): PaymentGateway
    {
        if (isset($this->resolved[$method])) {
            return $this->resolved[$method];
        }

        $driver = (string) config('payments.methods.'.$method.'.driver', 'unavailable');
        $class = config('payments.drivers.'.$driver);
        $gateway = is_string($class) && is_a($class, PaymentGateway::class, true)
            ? $this->container->make($class, ['method' => $method])
            : new UnavailablePaymentGateway($method);

        return $this->resolved[$method] = $gateway;
    }
}
