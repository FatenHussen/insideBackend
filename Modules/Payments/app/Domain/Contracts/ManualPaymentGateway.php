<?php

namespace Modules\Payments\Domain\Contracts;

/**
 * A method collected without a provider integration: the payer scans the
 * administration's QR code, pays in the provider's own app, and uploads the
 * transfer receipt. Staff confirm the payment from that receipt, so the
 * checkout has no payment page, and the gateway is never asked or called back.
 */
interface ManualPaymentGateway extends PaymentGateway
{
    /** How long the payer has, after opening the checkout, to upload the receipt. */
    public function proofWindowMinutes(): int;
}
