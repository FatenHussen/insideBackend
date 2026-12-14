<?php

namespace Modules\Moderation\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/** Review rule violations with stable documented codes. */
final class ModerationException extends RuntimeException implements BusinessRuleViolation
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

    /** FR-ADM-01 AC-4 / TS-35-05: another reviewer holds the item. */
    public static function lockedByAnotherReviewer(): self
    {
        return new self('REVIEW_TASK_LOCKED', 'Another reviewer is working on this item.', 409);
    }

    public static function claimRequired(): self
    {
        return new self('REVIEW_CLAIM_REQUIRED', 'Open (claim) the item before deciding; your claim may have expired.', 409);
    }

    public static function alreadyDecided(): self
    {
        return new self('REVIEW_TASK_CLOSED', 'This item has already been decided or is no longer current.', 409);
    }

    public static function unknownRejectionReason(): self
    {
        return new self('UNKNOWN_REJECTION_REASON', 'Choose an active rejection reason.', 422);
    }

    public static function reportAlreadyResolved(): self
    {
        return new self('REPORT_ALREADY_RESOLVED', 'This report has already been resolved.', 409);
    }

    public static function candidateAlreadyDecided(): self
    {
        return new self('DUPLICATE_ALREADY_DECIDED', 'This duplicate candidate has already been decided.', 409);
    }

    public static function listingNotReportable(): self
    {
        return new self('LISTING_NOT_REPORTABLE', 'Only a published listing can be reported.', 404);
    }
}
