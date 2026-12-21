<?php

namespace Modules\Services\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/**
 * Service request and service catalog rule violations (FR-SRV-01/02,
 * FR-ADM-08). Codes are stable; messages are safe to return to clients.
 */
final class ServiceRequestException extends RuntimeException implements BusinessRuleViolation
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

    public static function invalidTransition(string $from, string $to): self
    {
        return new self('SERVICE_REQUEST_INVALID_TRANSITION', "A service request cannot move from [$from] to [$to].", 409);
    }

    public static function notCancellable(): self
    {
        return new self('SERVICE_REQUEST_NOT_CANCELLABLE', 'An executed or already cancelled service request cannot be cancelled.', 409);
    }

    public static function notScheduled(): self
    {
        return new self('SERVICE_REQUEST_NOT_SCHEDULED', 'Only a scheduled service request can be rescheduled.', 409);
    }

    public static function closed(): self
    {
        return new self('SERVICE_REQUEST_CLOSED', 'The service request is already executed or cancelled.', 409);
    }

    public static function alreadyAssigned(): self
    {
        return new self('SERVICE_REQUEST_ALREADY_ASSIGNED', 'The service request is already assigned to a staff member.', 409);
    }

    public static function claimRequired(): self
    {
        return new self('SERVICE_REQUEST_CLAIM_REQUIRED', 'Claim the service request before acting on it.', 409);
    }

    public static function invalidAssignee(): self
    {
        return new self('SERVICE_REQUEST_INVALID_ASSIGNEE', 'The selected staff member cannot handle service requests.', 422);
    }

    public static function serviceTypeInUse(): self
    {
        return new self('SERVICE_TYPE_IN_USE', 'A service type with requests cannot be deleted; deactivate it instead.', 409);
    }

    public static function scheduleRequired(): self
    {
        return new self('SERVICE_REQUEST_SCHEDULE_REQUIRED', 'Scheduling a service request needs the appointment date and time.', 422);
    }
}
