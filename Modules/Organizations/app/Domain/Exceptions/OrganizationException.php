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

    public static function documentTypeUnknown(): self
    {
        return new self('ORGANIZATION_DOCUMENT_TYPE_UNKNOWN', 'This document is not on the office document list.', 422);
    }

    /** @param list<string> $missing */
    public static function documentsMissing(array $missing): self
    {
        return new self('ORGANIZATION_DOCUMENTS_MISSING', 'Upload every required document before submitting.', 422, ['missing' => $missing]);
    }

    /**
     * A developer or investment company is reviewed through its capability,
     * not through office verification. While the investments gate is closed
     * that review is not open yet.
     *
     * @param  list<string>  $capabilities
     */
    public static function notAnOffice(array $capabilities, bool $capabilityReviewOpen): self
    {
        return new self('ORGANIZATION_NOT_AN_OFFICE', 'This organization is not registered as a real estate office.', 409, [
            'capabilities' => $capabilities,
            'capability_review_open' => $capabilityReviewOpen,
        ]);
    }

    /** A customer owns at most one office. */
    public static function alreadyRegistered(): self
    {
        return new self('ORGANIZATION_ALREADY_REGISTERED', 'You already have an office. Open it instead of registering a new one.', 409);
    }

    /**
     * The profile and evidence are frozen while verification is pending or
     * after approval; they reopen only after a rejection or a change request.
     */
    public static function notEditable(string $verificationStatus): self
    {
        return new self('ORGANIZATION_NOT_EDITABLE', 'The office cannot be changed while its verification is pending or approved.', 409, ['verification_status' => $verificationStatus]);
    }

    public static function profileChangeAlreadyDecided(): self
    {
        return new self('PROFILE_CHANGE_ALREADY_DECIDED', 'This profile change has already been decided or replaced.', 409);
    }

    public static function verificationAlreadyDecided(): self
    {
        return new self('VERIFICATION_ALREADY_DECIDED', 'This verification request has already been decided.', 409);
    }

    /** The office changed its profile after submitting; the reviewer must see the new version. */
    public static function verificationProfileChanged(): self
    {
        return new self('VERIFICATION_PROFILE_CHANGED', 'The office profile changed after this request was submitted. Reload it before deciding.', 409);
    }

    /**
     * FR-ADM-01 AC-4: another reviewer has the request open. The code is the
     * one every review queue uses, so the dashboard handles it once.
     */
    public static function verificationLocked(): self
    {
        return new self('REVIEW_TASK_LOCKED', 'Another reviewer is working on this verification request.', 409);
    }

    /**
     * The owner acts on a suspended office. The code is the one capability
     * verification uses, so the app shows one office-suspended screen.
     */
    public static function suspended(): self
    {
        return new self('ORGANIZATION_SUSPENDED', 'The organization account is suspended.', 403);
    }

    public static function notActive(): self
    {
        return new self('ORGANIZATION_NOT_ACTIVE', 'Only an active office can be suspended.', 409);
    }

    public static function notSuspended(): self
    {
        return new self('ORGANIZATION_NOT_SUSPENDED', 'Only a suspended office can be reactivated.', 409);
    }
}
