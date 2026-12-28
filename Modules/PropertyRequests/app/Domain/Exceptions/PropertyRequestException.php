<?php

namespace Modules\PropertyRequests\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/**
 * Property request and offer rule violations. Codes are stable values for
 * API_CONVENTIONS; messages are safe to return to clients.
 */
final class PropertyRequestException extends RuntimeException implements BusinessRuleViolation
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

    /**
     * FR-REQ-02 AC-2 / UC-12 E1. The «عندك 3 طلبات مفتوحة» sheet (screen
     * 1:8361) lists the open requests with their title and stage.
     *
     * @param  list<array{id: string, reference: string, title: array{ar: string, en: string}, status: string, stage: string}>  $openRequests
     */
    public static function openRequestLimitReached(int $limit, array $openRequests = []): self
    {
        return new self('OPEN_REQUEST_LIMIT_REACHED', 'You already have 3 open requests. Close one of them from "My requests" to send a new one.', 409, [
            'open_count' => count($openRequests),
            'open_limit' => $limit,
            'open_requests' => $openRequests,
        ]);
    }

    /** Screen 1:10385 «حذف»: only a rejected or closed request can be removed from «طلباتي». */
    public static function notDeletable(): self
    {
        return new self('REQUEST_NOT_DELETABLE', 'Only a rejected or closed request can be deleted. Close the request first.', 409);
    }

    public static function invalidTransition(): self
    {
        return new self('INVALID_REQUEST_TRANSITION', 'This action is not allowed in the request\'s current status.', 409);
    }

    public static function notEditable(): self
    {
        return new self('REQUEST_NOT_EDITABLE', 'A closed or rejected request can no longer be edited.', 409);
    }

    public static function mergeSameRequest(): self
    {
        return new self('MERGE_SAME_REQUEST', 'A request cannot be merged into itself.', 422);
    }

    public static function mergeDifferentSeeker(): self
    {
        return new self('MERGE_DIFFERENT_SEEKER', 'Only requests of the same seeker can be merged.', 422);
    }

    public static function mergeSourceNotPending(): self
    {
        return new self('MERGE_SOURCE_NOT_PENDING', 'Only a request still pending review can be merged as a duplicate.', 409);
    }

    public static function mergeTargetNotOpen(): self
    {
        return new self('MERGE_TARGET_NOT_OPEN', 'The target request is closed or rejected.', 409);
    }

    public static function assigneeNotEligible(): self
    {
        return new self('ASSIGNEE_NOT_ELIGIBLE', 'The selected staff member cannot work on property requests.', 422);
    }

    public static function offersNotAllowed(): self
    {
        return new self('OFFERS_NOT_ALLOWED', 'Offers can be sent only for an accepted open request.', 409);
    }

    public static function listingNotOfferable(): self
    {
        return new self('LISTING_NOT_OFFERABLE', 'One or more selected properties are not publicly available.', 422);
    }

    public static function offerUnavailable(): self
    {
        return new self('OFFER_UNAVAILABLE', 'This property is no longer available.', 409);
    }

    public static function offerAlreadyAnswered(): self
    {
        return new self('OFFER_ALREADY_ANSWERED', 'This offer already has a different response.', 409);
    }

    public static function noPendingContinuationQuestion(): self
    {
        return new self('NO_PENDING_CONTINUATION_QUESTION', 'There is no pending "still searching?" question for this request.', 409);
    }
}
