<?php

namespace Modules\Payments\Domain;

use Carbon\CarbonImmutable;

/**
 * Where the payer completes a checkout, and the provider's reference for it.
 * A manual transfer has no payment page, so its URL is null.
 */
final readonly class GatewayCheckout
{
    public function __construct(
        public ?string $checkoutUrl,
        public string $gatewayReference,
        public ?CarbonImmutable $expiresAt = null,
    ) {}
}
