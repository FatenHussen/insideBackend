<?php

namespace Modules\Organizations\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/** Developer and investment-company capability rule violations (FR-INV-01). */
final class CapabilityException extends RuntimeException implements BusinessRuleViolation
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

    public static function notRequested(): self
    {
        return new self('CAPABILITY_NOT_REQUESTED', 'Request this capability for the organization first.', 409);
    }

    /** Evidence can change only while the capability is not under review or active. */
    public static function notEditable(): self
    {
        return new self('CAPABILITY_NOT_EDITABLE', 'This capability cannot be changed in its current state.', 409);
    }

    public static function unknownDocumentType(): self
    {
        return new self('CAPABILITY_DOCUMENT_TYPE_UNKNOWN', 'This document is not required for the selected capability.', 422);
    }

    /** @param list<string> $missing */
    public static function documentsMissing(array $missing): self
    {
        return new self('CAPABILITY_DOCUMENTS_MISSING', 'Upload every required document before submitting.', 422, ['missing' => $missing]);
    }

    public static function organizationSuspended(): self
    {
        return new self('ORGANIZATION_SUSPENDED', 'The organization account is suspended.', 403);
    }

    /** A second or stale decision on a request that is no longer pending. */
    public static function alreadyDecided(): self
    {
        return new self('CAPABILITY_REQUEST_ALREADY_DECIDED', 'This capability request has already been decided.', 409);
    }

    public static function requirementExists(): self
    {
        return new self('DOCUMENT_REQUIREMENT_EXISTS', 'A requirement with this code already exists for the type.', 409);
    }
}
