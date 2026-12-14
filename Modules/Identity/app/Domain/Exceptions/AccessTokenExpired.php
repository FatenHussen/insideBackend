<?php

namespace Modules\Identity\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use RuntimeException;

/**
 * A bearer token that existed but is no longer usable because it passed its
 * expiry or its inactivity window. The token is deleted before this is thrown,
 * so the client must sign in again.
 */
final class AccessTokenExpired extends RuntimeException implements BusinessRuleViolation
{
    public function __construct()
    {
        parent::__construct('The access token has expired. Sign in again.');
    }

    public function errorCode(): string
    {
        return 'TOKEN_EXPIRED';
    }

    public function safeMessage(): string
    {
        return 'The access token has expired. Sign in again.';
    }

    public function httpStatus(): int
    {
        return 401;
    }
}
