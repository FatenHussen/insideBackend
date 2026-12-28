<?php

namespace Modules\Investments\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/** Investments rule violations with stable documented codes and safe messages. */
final class InvestmentException extends RuntimeException implements BusinessRuleViolation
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

    /** UC-31/UC-33 precondition: an active, verified capability. */
    public static function capabilityNotActive(string $capability): self
    {
        return new self('CAPABILITY_NOT_ACTIVE', 'An active verified account of this type is required.', 403, ['capability' => $capability]);
    }

    public static function projectNotEditable(): self
    {
        return new self('PROJECT_NOT_EDITABLE', 'This project cannot be changed in its current state.', 409);
    }

    public static function unitNotFound(): self
    {
        return new self('PROJECT_UNIT_NOT_FOUND', 'This unit does not belong to the project.', 404);
    }

    /** UC-31 ر1: a project without units cannot be submitted. */
    public static function unitsRequired(): self
    {
        return new self('PROJECT_UNITS_REQUIRED', 'Add at least one unit before submitting the project.', 422);
    }

    /** @param list<string> $missing */
    public static function projectIncomplete(array $missing): self
    {
        return new self('PROJECT_INCOMPLETE', 'The project is missing required information.', 422, ['missing' => $missing]);
    }

    public static function projectNotPublished(): self
    {
        return new self('PROJECT_NOT_PUBLISHED', 'Progress can be updated only on a published project.', 409);
    }

    public static function progressUpdatePending(): self
    {
        return new self('PROGRESS_UPDATE_PENDING', 'A progress update for this project is already waiting for review.', 409);
    }

    /** UC-32 ر1: a lower percentage needs explicit confirmation and a reason. */
    public static function decreaseNotConfirmed(int $current): self
    {
        return new self('PROGRESS_DECREASE_NOT_CONFIRMED', 'The new percentage is lower than the current one; confirm the decrease and give a reason.', 422, ['current_percentage' => $current]);
    }

    public static function opportunityNotEditable(): self
    {
        return new self('OPPORTUNITY_NOT_EDITABLE', 'This opportunity cannot be changed in its current state.', 409);
    }

    /** UC-33 ر1. */
    public static function fundsReturnBeforeStart(): self
    {
        return new self('FUNDS_RETURN_BEFORE_INVESTMENT_START', 'The funds return date must be after the investment start date.', 422);
    }

    public static function collectionClosesAfterStart(): self
    {
        return new self('COLLECTION_CLOSES_AFTER_INVESTMENT_START', 'Collection must close on or before the investment start date.', 422);
    }

    public static function minimumExceedsCost(): self
    {
        return new self('MINIMUM_PARTICIPATION_EXCEEDS_COST', 'The minimum participation cannot exceed the full cost.', 422);
    }

    public static function mediaLimitReached(int $limit): self
    {
        return new self('MEDIA_LIMIT_REACHED', 'The maximum number of files has been reached.', 422, ['limit' => $limit]);
    }

    public static function invalidMedia(): self
    {
        return new self('INVALID_MEDIA', 'The file could not be processed.', 422);
    }

    /** BR-27: nothing is submitted or published without a disclaimer in force. */
    public static function disclaimerNotPublished(): self
    {
        return new self('DISCLAIMER_NOT_PUBLISHED', 'The investment disclaimer has not been published yet.', 409);
    }

    /** FR-INV-05 AC-2: the seeker must acknowledge the version in force now. */
    public static function disclaimerVersionMismatch(string $currentVersionId): self
    {
        return new self('DISCLAIMER_VERSION_MISMATCH', 'Read and acknowledge the current disclaimer to register interest.', 422, ['current_disclaimer_version_id' => $currentVersionId]);
    }

    /** Closing and completion updates apply only to a published opportunity. */
    public static function opportunityNotPublished(): self
    {
        return new self('OPPORTUNITY_NOT_PUBLISHED', 'This action is available only on a published opportunity.', 409);
    }

    public static function completionUpdatePending(): self
    {
        return new self('COMPLETION_UPDATE_PENDING', 'A completion update for this opportunity is already waiting for review.', 409);
    }

    /** The upper end of the expected return range («12–16%») is below its lower end. */
    public static function expectedReturnRangeInvalid(): self
    {
        return new self('EXPECTED_RETURN_RANGE_INVALID', 'The maximum expected return must be at least the minimum.', 422);
    }

    public static function opportunityClosed(): self
    {
        return new self('OPPORTUNITY_CLOSED', 'Registration of interest for this opportunity has closed.', 409);
    }

    public static function reviewAlreadyDecided(): self
    {
        return new self('REVIEW_ALREADY_DECIDED', 'This item has already been decided.', 409);
    }

    public static function reviewLocked(): self
    {
        return new self('REVIEW_LOCKED_BY_ANOTHER_REVIEWER', 'Another reviewer is working on this item.', 409);
    }

    public static function claimRequired(): self
    {
        return new self('REVIEW_CLAIM_REQUIRED', 'Claim the item before deciding on it.', 409);
    }

    public static function decisionNotAllowed(): self
    {
        return new self('REVIEW_DECISION_NOT_ALLOWED', 'A progress or completion update can only be approved or rejected.', 422);
    }

    public static function notPublishableAsInside(): self
    {
        return new self('NOT_AN_INSIDE_DRAFT', 'Only an INSIDE draft can be published directly by INSIDE.', 409);
    }
}
