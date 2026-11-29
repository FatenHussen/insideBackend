<?php

namespace App\Shared\Contracts;

/**
 * A domain rule violation that is safe to surface through the API error
 * envelope. API_CONVENTIONS requires every business exception to carry a stable
 * documented code and a message free of internal detail, so implementations
 * return a curated code and message rather than leaking the exception text.
 */
interface BusinessRuleViolation
{
    /** Stable UPPER_SNAKE_CASE error code documented in API_CONVENTIONS. */
    public function errorCode(): string;

    /** Operator-safe message containing no paths, SQL, secrets or traces. */
    public function safeMessage(): string;

    /** HTTP status this violation maps to. */
    public function httpStatus(): int;
}
