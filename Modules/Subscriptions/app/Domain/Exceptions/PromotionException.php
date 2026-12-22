<?php

namespace Modules\Subscriptions\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/** FR-OFC-09 / UC-28 paid promotion rule violations with stable documented codes. */
final class PromotionException extends RuntimeException implements BusinessRuleViolation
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

    /** UC-28 precondition: an office with a live package. */
    public static function subscriptionRequired(): self
    {
        return new self('ACTIVE_SUBSCRIPTION_REQUIRED', 'Promotion needs an active package for the office.', 409);
    }

    public static function optionUnknown(string $placement, string $targetType, int $days): self
    {
        return new self('PROMOTION_OPTION_UNKNOWN', 'This promotion placement and duration is not offered.', 422,
            ['placement' => $placement, 'target_type' => $targetType, 'days' => $days]);
    }

    public static function targetNotPromotable(): self
    {
        return new self('PROMOTION_TARGET_NOT_PROMOTABLE', 'Only the office page or one of its listings visible to the public can be promoted.', 409);
    }

    /** UC-28 ر1: no room in the placement for the chosen dates; the nearest free start is suggested. */
    public static function slotUnavailable(?string $earliestStartsAt): self
    {
        return new self('PROMOTION_SLOT_UNAVAILABLE', 'This placement is full for the chosen dates.', 409, ['earliest_starts_at' => $earliestStartsAt]);
    }
}
