<?php

namespace Modules\Payments\Domain;

use Carbon\CarbonImmutable;

/** Where the payer completes a checkout, and the provider's reference for it. */
final readonly class GatewayCheckout
{
    public function __construct(
        public string $checkoutUrl,
        public string $gatewayReference,
        public ?CarbonImmutable $expiresAt = null,
    ) {}
}
