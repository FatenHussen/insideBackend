<?php

namespace Modules\Identity\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/**
 * Customer account administration rule violations (UC-52). Codes are the
 * stable documented values in API_CONVENTIONS; messages are safe to return.
 */
final class CustomerAccountException extends RuntimeException implements BusinessRuleViolation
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

    /** Only an active account can be suspended. */
    public static function notActive(): self
    {
        return new self('CUSTOMER_NOT_ACTIVE', 'Only an active customer account can be suspended.', 409);
    }

    /** Only a suspended account can be reactivated; an account in deletion never is. */
    public static function notSuspended(): self
    {
        return new self('CUSTOMER_NOT_SUSPENDED', 'Only a suspended customer account can be reactivated.', 409);
    }
}
