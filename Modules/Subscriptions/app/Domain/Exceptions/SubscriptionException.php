<?php

namespace Modules\Subscriptions\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/**
 * Subscription lifecycle rule violations. Codes are the stable documented
 * values in API_CONVENTIONS; messages are safe to return to clients.
 */
final class SubscriptionException extends RuntimeException implements BusinessRuleViolation
{
    private function __construct(private string $errorCode, private string $safeMessage, private int $httpStatus)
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

    public static function trialAlreadyClaimed(): self
    {
        return new self('TRIAL_ALREADY_CLAIMED', 'A free trial has already been used for this commercial registration.', 409);
    }

    public static function trialNotAvailableForPackage(): self
    {
        return new self('TRIAL_NOT_AVAILABLE', 'The selected package does not offer a free trial.', 422);
    }

    public static function activeSubscriptionExists(): self
    {
        return new self('ACTIVE_SUBSCRIPTION_EXISTS', 'This organization already has a scheduled or active subscription.', 409);
    }

    /** A suspended office cannot spend its one trial or start a package. */
    public static function organizationSuspended(): self
    {
        return new self('ORGANIZATION_SUSPENDED', 'The organization account is suspended.', 403);
    }

    public static function organizationNotVerified(): self
    {
        return new self('ORGANIZATION_NOT_VERIFIED', 'The organization must be verified before a subscription can start.', 409);
    }

    public static function missingCommercialRegistration(): self
    {
        return new self('MISSING_COMMERCIAL_REGISTRATION', 'The organization has no canonical commercial registration on record.', 422);
    }

    /** Prices in different currencies are never compared or converted (GAP-011). */
    public static function packageCurrencyMismatch(): self
    {
        return new self('PACKAGE_CURRENCY_MISMATCH', 'The current and selected packages are priced in different currencies.', 422);
    }

    /** Only a move to a cheaper package waits for renewal; upgrades and renewals are paid. */
    public static function packageChangeNotDowngrade(): self
    {
        return new self('PACKAGE_CHANGE_NOT_DOWNGRADE', 'Only a downgrade can be scheduled for the next renewal.', 422);
    }

    public static function scheduledChangeNotFound(): self
    {
        return new self('SCHEDULED_CHANGE_NOT_FOUND', 'There is no pending package change to cancel.', 404);
    }

    public static function packageVersionNotPublished(): self
    {
        return new self('PACKAGE_VERSION_NOT_PUBLISHED', 'Only a published package version can be subscribed to.', 422);
    }

    /** UC-26: the next period of the package is already paid for. */
    public static function renewalAlreadyScheduled(): self
    {
        return new self('RENEWAL_ALREADY_SCHEDULED', 'The next period of this package is already paid.', 409);
    }

    public static function subscriptionNotActive(): self
    {
        return new self('SUBSCRIPTION_NOT_ACTIVE', 'The subscription does not currently grant entitlement.', 409);
    }

    public static function allowanceExhausted(): self
    {
        return new self('ALLOWANCE_EXHAUSTED', 'The remaining allowance for this feature is insufficient.', 409);
    }

    public static function unknownFeature(): self
    {
        return new self('UNKNOWN_FEATURE', 'The requested feature is not part of a package entitlement.', 422);
    }

    public static function listingNotPublishable(): self
    {
        return new self('LISTING_NOT_PUBLISHABLE', 'Only published listings of this office can be selected.', 422);
    }

    public static function listingAlreadyRequested(): self
    {
        return new self('LISTING_ALREADY_REQUESTED', 'This listing was already selected for publication this month.', 409);
    }

    public static function socialPublicationTransition(): self
    {
        return new self('SOCIAL_PUBLICATION_INVALID_TRANSITION', 'This publication request cannot change to that state.', 409);
    }

    public static function invalidQuantity(): self
    {
        return new self('INVALID_QUANTITY', 'The consumed quantity must be at least one.', 422);
    }

    /** A published or retired package version is immutable; only a draft may change or be published. */
    public static function packageVersionNotDraft(): self
    {
        return new self('PACKAGE_VERSION_NOT_DRAFT', 'Only a draft package version can be changed or published.', 409);
    }

    /** Only a scheduled or active promotion can be cancelled. */
    public static function promotionNotCancellable(): self
    {
        return new self('PROMOTION_NOT_CANCELLABLE', 'This promotion has already ended or been cancelled.', 409);
    }
}
