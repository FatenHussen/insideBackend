<?php

namespace Modules\Content\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/** Legal page rule violations with stable documented codes and safe messages. */
final class LegalPageException extends RuntimeException implements BusinessRuleViolation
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

    /** @return array<string, mixed> */
    public function details(): array
    {
        return [];
    }

    /** A published version is what users read and accepted; it is never edited. */
    public static function alreadyPublished(): self
    {
        return new self('LEGAL_PAGE_PUBLISHED', 'A published version cannot be changed; create a new version instead.', 409);
    }
}
