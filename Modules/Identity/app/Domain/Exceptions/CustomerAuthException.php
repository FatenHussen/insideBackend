<?php

namespace Modules\Identity\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/**
 * Regular-customer register/login split. Codes are the stable documented
 * values in API_CONVENTIONS; messages are safe to return.
 */
final class CustomerAuthException extends RuntimeException implements BusinessRuleViolation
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

    /** Register is only for a phone that has no account yet. */
    public static function phoneAlreadyRegistered(): self
    {
        return new self('PHONE_ALREADY_REGISTERED', 'This phone number is already registered. Sign in instead.', 409);
    }

    /** Login is only for a phone that already completed registration. */
    public static function phoneNotRegistered(): self
    {
        return new self('PHONE_NOT_REGISTERED', 'This phone number is not registered. Register first.', 404);
    }
}
