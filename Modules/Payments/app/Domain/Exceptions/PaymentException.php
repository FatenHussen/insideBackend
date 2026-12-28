<?php

namespace Modules\Payments\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/** Payment rule violations with stable documented codes. */
final class PaymentException extends RuntimeException implements BusinessRuleViolation
{
    /** @param array<string, mixed> $details */
    private function __construct(private string $errorCode, private string $safeMessage, private int $httpStatus, private array $details = [])
    {
        parent::__construct($safeMessage);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function safeMessage(): string
    {
        return $this->safeMessage;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return $this->details;
    }

    /** The method exists but has no working gateway driver yet (GAP-012). */
    public static function gatewayUnavailable(string $method): self
    {
        return new self('PAYMENT_GATEWAY_UNAVAILABLE', 'Online payment is not available yet. Please try again later.', 503, ['method' => $method]);
    }

    public static function methodNotEnabled(string $method): self
    {
        return new self('PAYMENT_METHOD_NOT_ENABLED', 'This payment method is not enabled.', 422, ['method' => $method]);
    }

    /** A downgrade is scheduled for renewal without payment (BR-30). */
    public static function downgradeNotPayable(): self
    {
        return new self('PACKAGE_CHANGE_NOT_PAYABLE', 'A lower package takes effect at renewal and is scheduled without payment.', 422);
    }

    public static function nothingToPay(): self
    {
        return new self('PAYMENT_NOTHING_TO_PAY', 'There is nothing to pay for this choice.', 422);
    }

    public static function exchangeRateMissing(string $from, string $to): self
    {
        return new self('EXCHANGE_RATE_MISSING', 'No exchange rate is set to convert the price to the gateway currency.', 422, ['from' => $from, 'to' => $to]);
    }

    public static function renewalAlreadyScheduled(): self
    {
        return new self('RENEWAL_ALREADY_SCHEDULED', 'The next period of this package is already paid.', 409);
    }

    public static function subscriptionExistsForNewCheckout(): self
    {
        return new self('ACTIVE_SUBSCRIPTION_EXISTS', 'The office already has a scheduled or active subscription.', 409);
    }

    public static function organizationRequired(): self
    {
        return new self('OFFICE_REQUIRED', 'Only a verified, active office can buy a package.', 403);
    }

    public static function listingNotFeaturable(): self
    {
        return new self('LISTING_NOT_FEATURABLE', 'Only a listing visible to the public can be featured.', 409);
    }

    public static function listingAlreadyFeatured(): self
    {
        return new self('LISTING_ALREADY_FEATURED', 'This listing is already featured.', 409);
    }

    public static function featuringOptionUnknown(int $days): self
    {
        return new self('FEATURING_OPTION_UNKNOWN', 'This featuring duration is not offered.', 422, ['days' => $days]);
    }

    public static function checkoutPending(string $paymentId): self
    {
        return new self('PAYMENT_ALREADY_PENDING', 'A payment for the same purchase is still waiting for the gateway.', 409, ['payment_id' => $paymentId]);
    }

    public static function notPending(): self
    {
        return new self('PAYMENT_NOT_PENDING', 'This payment is no longer waiting for the gateway.', 409);
    }

    public static function notFulfillable(): self
    {
        return new self('PAYMENT_NOT_FULFILLABLE', 'Only a succeeded payment whose purchase was not applied can be retried.', 409);
    }

    public static function invalidCallback(): self
    {
        return new self('PAYMENT_CALLBACK_INVALID', 'The gateway notification could not be verified.', 400);
    }

    /** A manual transfer is confirmed by staff from the payer's receipt; no gateway can be asked. */
    public static function reviewedManually(): self
    {
        return new self('PAYMENT_REVIEWED_MANUALLY', 'This payment is confirmed by reviewing the transfer receipt, not by the gateway.', 409);
    }

    /** A receipt upload or a staff review on a payment the gateway confirms by itself. */
    public static function notManualTransfer(): self
    {
        return new self('PAYMENT_NOT_MANUAL_TRANSFER', 'This payment is confirmed by its gateway; no transfer receipt is reviewed.', 409);
    }

    /** The QR code and account belong to manual transfer methods only. */
    public static function methodNotManual(string $method): self
    {
        return new self('PAYMENT_METHOD_NOT_MANUAL', 'This payment method is collected by its gateway and has no QR code.', 409, ['method' => $method]);
    }

    /** The receipt is uploaded while the payment waits for it or for review, never after it closed. */
    public static function notAwaitingProof(): self
    {
        return new self('PAYMENT_NOT_AWAITING_PROOF', 'This payment no longer accepts a transfer receipt. Start a new payment if you still need to pay.', 409);
    }

    /** The same receipt image or transfer number already backs another payment. */
    public static function proofAlreadyUsed(): self
    {
        return new self('PAYMENT_PROOF_ALREADY_USED', 'This transfer receipt is already used for another payment.', 409);
    }

    public static function notReviewable(): self
    {
        return new self('PAYMENT_NOT_REVIEWABLE', 'This payment cannot be approved or rejected in its current state.', 409);
    }
}
