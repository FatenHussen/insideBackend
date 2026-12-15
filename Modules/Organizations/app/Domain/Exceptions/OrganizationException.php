<?php

namespace Modules\Organizations\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/** Office profile and verification rule violations with stable documented codes. */
final class OrganizationException extends RuntimeException implements BusinessRuleViolation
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
     * Onboarding may skip the commercial registration number, but reviewers
     * verify an office against it, so it must be on the profile first.
     */
    public static function registrationNumberRequired(): self
    {
        return new self('ORGANIZATION_REGISTRATION_NUMBER_REQUIRED', 'Add the commercial registration number before submitting the office for verification.', 422, ['field' => 'commercial_registration_number']);
    }
}
