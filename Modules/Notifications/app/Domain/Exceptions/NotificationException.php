<?php

namespace Modules\Notifications\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/** Notification and campaign rule violations with stable documented codes. */
final class NotificationException extends RuntimeException implements BusinessRuleViolation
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

    public static function campaignNotDraft(): self
    {
        return new self('CAMPAIGN_NOT_DRAFT', 'Only a draft campaign can be edited or sent.', 409);
    }

    public static function campaignNotDeletable(): self
    {
        return new self('CAMPAIGN_NOT_DELETABLE', 'Only a draft, or a campaign cancelled before sending, can be deleted.', 409);
    }

    public static function campaignNotCancellable(): self
    {
        return new self('CAMPAIGN_NOT_CANCELLABLE', 'A campaign that is sending or sent cannot be cancelled.', 409);
    }
}
