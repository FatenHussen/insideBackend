<?php

namespace App\Shared\Contracts;

use App\Shared\Payments\VerifiedPayment;

/**
 * Applies what a gateway-confirmed payment bought (FR-PAY-01 AC-1: nothing
 * paid is activated before the gateway confirms). The module that owns the
 * purchased thing implements this and tags it `inside.payment_fulfillers`,
 * so Payments never reaches into Subscriptions or Listings to activate, and
 * those modules never depend on Payments.
 *
 * Implementations must be idempotent per payment id: a retried fulfilment
 * returns the outcome of the first one instead of applying it twice.
 */
interface PaymentFulfiller
{
    public function supports(string $purpose): bool;

    /**
     * Apply the purchase. When it can no longer be applied (the office got a
     * package meanwhile, the listing was archived), throw an exception that
     * implements BusinessRuleViolation; Payments records it for the team.
     *
     * @return array{type: string, id: string, summary: array<string, scalar|null>}
     */
    public function fulfill(VerifiedPayment $payment): array;
}
