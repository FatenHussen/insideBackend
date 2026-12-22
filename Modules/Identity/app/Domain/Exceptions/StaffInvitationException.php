<?php

namespace Modules\Identity\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/**
 * Staff invitation rule violations (UC-48). Codes are the stable documented
 * values in API_CONVENTIONS; messages are safe to return. An unknown, used or
 * revoked token share one code, so a response never tells which it was.
 */
final class StaffInvitationException extends RuntimeException implements BusinessRuleViolation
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

    /** The token is unknown, already used, revoked, or its account no longer awaits it. */
    public static function invalid(): self
    {
        return new self('STAFF_INVITATION_INVALID', 'This invitation link is not valid. Ask an administrator to send a new invitation.', 422);
    }

    /** The token is genuine but past its expiry; an administrator can resend it. */
    public static function expired(): self
    {
        return new self('STAFF_INVITATION_EXPIRED', 'This invitation link has expired. Ask an administrator to send a new invitation.', 422);
    }

    /** Only an account still waiting to accept its invitation can be sent a new one. */
    public static function notPending(): self
    {
        return new self('STAFF_INVITATION_NOT_PENDING', 'This staff member has no pending invitation.', 409);
    }
}
