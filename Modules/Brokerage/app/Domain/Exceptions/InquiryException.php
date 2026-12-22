<?php

namespace Modules\Brokerage\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/**
 * Inquiry, deal and commission rule violations (FR-SRCH-06, FR-ADM-03). Codes
 * are stable; messages are safe to return to clients.
 */
final class InquiryException extends RuntimeException implements BusinessRuleViolation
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

    /** Office listings are contacted directly through the office (UC-08), not through INSIDE. */
    public static function listingNotBrokered(): self
    {
        return new self('INQUIRY_LISTING_NOT_BROKERED', 'Only listings published by an owner through INSIDE accept inquiries; contact the office directly.', 422);
    }

    public static function ownListing(): self
    {
        return new self('INQUIRY_OWN_LISTING', 'You cannot inquire about your own listing.', 422);
    }

    public static function inquiryNotRecorded(): self
    {
        return new self('INQUIRY_NOT_RECORDED', 'The inquiry could not be recorded. Retry the request.', 409);
    }

    public static function invalidStageTransition(string $from, string $to): self
    {
        return new self('INQUIRY_INVALID_STAGE_TRANSITION', "An inquiry at stage {$from} cannot move to {$to}.", 409);
    }

    public static function dealStageRequiresDeal(): self
    {
        return new self('INQUIRY_DEAL_REQUIRES_RECORD', 'Move an inquiry to the deal stage by recording the deal.', 409);
    }

    public static function inquiryClosed(): self
    {
        return new self('INQUIRY_CLOSED', 'This inquiry is closed and can no longer change.', 409);
    }

    public static function assigneeIneligible(): self
    {
        return new self('INQUIRY_ASSIGNEE_INELIGIBLE', 'The selected staff member is not active or cannot follow up inquiries.', 422);
    }

    public static function dealNotAllowedAtStage(string $stage): self
    {
        return new self('DEAL_NOT_ALLOWED_AT_STAGE', "A deal can only be recorded from the negotiation stage, not {$stage}.", 409);
    }

    public static function dealAlreadyRecorded(): self
    {
        return new self('DEAL_ALREADY_RECORDED', 'A deal has already been recorded for this inquiry.', 409);
    }

    public static function commissionRequiresDeal(): self
    {
        return new self('COMMISSION_REQUIRES_DEAL', 'Record the deal before its commission.', 409);
    }

    public static function commissionAlreadyRecorded(): self
    {
        return new self('COMMISSION_ALREADY_RECORDED', 'A commission has already been recorded for this deal; correct it through the adjustment instead.', 409);
    }

    public static function commissionNotRecorded(): self
    {
        return new self('COMMISSION_NOT_RECORDED', 'No commission has been recorded for this inquiry.', 409);
    }

    public static function commissionAlreadyCollected(): self
    {
        return new self('COMMISSION_ALREADY_COLLECTED', 'This commission is already marked as collected.', 409);
    }

    public static function collectionExceedsBalance(string $remaining): self
    {
        return new self('COLLECTION_EXCEEDS_BALANCE', 'The collected amount must be more than zero and not exceed the remaining balance.', 422, ['remaining_amount' => $remaining]);
    }

    public static function adjustmentBelowCollected(string $collected): self
    {
        return new self('COMMISSION_BELOW_COLLECTED', 'The corrected amount must be more than zero and not below what has already been collected.', 422, ['collected_amount' => $collected]);
    }

    public static function collectionAlreadyReversed(): self
    {
        return new self('COLLECTION_ALREADY_REVERSED', 'This collection has already been reversed.', 409);
    }
}
