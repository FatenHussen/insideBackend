<?php

namespace Modules\Brokerage\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/**
 * Terms versioning rule violations. Codes are the stable documented values in
 * API_CONVENTIONS; messages are safe to return to clients.
 */
final class BrokerageTermsException extends RuntimeException implements BusinessRuleViolation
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

    public static function onlyDraftIsEditable(): self
    {
        return new self('TERMS_VERSION_IMMUTABLE', 'A published or retired terms version cannot be edited.', 409);
    }

    public static function onlyDraftIsPublishable(): self
    {
        return new self('TERMS_VERSION_NOT_DRAFT', 'Only a draft terms version can be published.', 409);
    }

    public static function onlyDraftIsDeletable(): self
    {
        return new self('TERMS_VERSION_NOT_DRAFT', 'Only an unpublished draft terms version can be deleted.', 409);
    }

    public static function versionHasConsent(): self
    {
        return new self('TERMS_VERSION_HAS_CONSENT', 'A terms version that has been accepted cannot be deleted.', 409);
    }

    public static function onlyPublishedIsAcceptable(): self
    {
        return new self('TERMS_VERSION_NOT_PUBLISHED', 'Only the published terms version can be accepted.', 409);
    }

    public static function versionNumberTaken(): self
    {
        return new self('TERMS_VERSION_NUMBER_TAKEN', 'A concurrent draft took that version number. Retry the request.', 409);
    }

    public static function consentNotRecorded(): self
    {
        return new self('CONSENT_NOT_RECORDED', 'The consent could not be recorded.', 409);
    }
}
