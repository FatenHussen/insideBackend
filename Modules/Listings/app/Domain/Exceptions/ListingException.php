<?php

namespace Modules\Listings\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/** Listing rule violations with stable documented codes and safe messages. */
final class ListingException extends RuntimeException implements BusinessRuleViolation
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

    /** FR-LST-08: an individual account may hold three active listings. */
    public static function ownerLimitReached(int $limit): self
    {
        return new self('LISTING_LIMIT_REACHED', 'You already have the maximum number of active listings. Convert to an office account to publish more.', 409, ['limit' => $limit, 'upgrade' => 'office_account']);
    }

    /** FR-LST-03 AC-2: the office reached its package limit. */
    public static function officeLimitReached(int $limit): self
    {
        return new self('LISTING_LIMIT_REACHED', 'Your package listing limit has been reached. Upgrade your package to publish more.', 409, ['limit' => $limit, 'upgrade' => 'package']);
    }

    /**
     * @param  string  $reason  no_office | office_not_verified | no_package, as eligibility reports it.
     */
    public static function officeNotEntitled(string $reason = 'no_package'): self
    {
        return new self('OFFICE_NOT_ENTITLED', 'The office needs to be verified and to hold an active package or trial to publish.', 409, ['upgrade' => 'package', 'reason' => $reason]);
    }

    /** The office is suspended; the code is the one capability verification uses. */
    public static function organizationSuspended(): self
    {
        return new self('ORGANIZATION_SUSPENDED', 'The organization account is suspended.', 403, ['reason' => 'office_suspended']);
    }

    public static function notEditable(): self
    {
        return new self('LISTING_NOT_EDITABLE', 'This listing cannot be edited in its current state.', 409);
    }

    public static function revisionAlreadyPending(): self
    {
        return new self('REVISION_ALREADY_PENDING', 'An edit of this listing is already waiting for review.', 409);
    }

    /** @param array<string, list<string>> $errors */
    public static function incomplete(array $errors): self
    {
        return new self('LISTING_INCOMPLETE', 'The listing is missing required information.', 422, ['errors' => $errors]);
    }

    public static function termsNotPublished(): self
    {
        return new self('TERMS_VERSION_NOT_PUBLISHED', 'Brokerage terms are not available yet; owner listings cannot be submitted.', 409);
    }

    /** FR-LST-01 AC-3: consent must target the version in force now. */
    public static function termsVersionMismatch(): self
    {
        return new self('TERMS_VERSION_MISMATCH', 'Accept the current version of the brokerage terms to submit.', 422);
    }

    public static function imageLimitReached(): self
    {
        return new self('IMAGE_LIMIT_REACHED', 'A listing may have at most 20 images.', 422);
    }

    public static function invalidImage(): self
    {
        return new self('INVALID_IMAGE', 'The image could not be processed.', 422);
    }

    public static function staleRevision(): self
    {
        return new self('STALE_REVISION', 'The listing changed since this revision was submitted.', 409);
    }

    public static function invalidTransition(): self
    {
        return new self('INVALID_LISTING_TRANSITION', 'This action is not allowed in the listing\'s current state.', 409);
    }

    public static function notFeaturable(): self
    {
        return new self('LISTING_NOT_FEATURABLE', 'Only a published office listing can be featured from package credit.', 409);
    }

    /** A bought featuring is not refunded, so it is not cancelled from the app. */
    public static function paidFeaturingNotCancellable(): self
    {
        return new self('FEATURING_PAID_NOT_CANCELLABLE', 'A paid featuring cannot be cancelled.', 409);
    }

    public static function alreadyFeatured(): self
    {
        return new self('LISTING_ALREADY_FEATURED', 'This listing already has an active or scheduled featuring.', 409);
    }

    public static function noAvailabilityQuestion(): self
    {
        return new self('NO_AVAILABILITY_QUESTION', 'There is no availability question to answer for this listing.', 409);
    }
}
