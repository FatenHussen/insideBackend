<?php

namespace Modules\Identity\Domain\Exceptions;

use App\Shared\Contracts\BusinessRuleViolation;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use RuntimeException;

/**
 * Regular-customer register/login split. Codes are the stable documented
 * values in API_CONVENTIONS; messages are safe to return.
 */
final class CustomerAuthException extends RuntimeException implements BusinessRuleViolation
{
    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string>  $headers
     */
    private function __construct(private string $errorCode, private string $safeMessage, private int $httpStatus, private array $details = [], private array $headers = [])
    {
        parent::__construct($safeMessage);
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        return $this->details;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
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

    /**
     * A wrong code on a valid challenge. `code` keeps clients that read
     * details.code working; the counts let the code screen say how many tries
     * are left. An expired, replaced or foreign challenge stays a plain
     * VALIDATION_ERROR on `code`, so the app can ask for a new code instead.
     */
    public static function otpCodeIncorrect(int $attemptsRemaining, int $attemptLimit): self
    {
        return new self('OTP_CODE_INCORRECT', 'The verification code is incorrect.', 422, [
            'code' => ['The verification code is incorrect.'],
            'attempts_remaining' => max(0, $attemptsRemaining),
            'attempt_limit' => $attemptLimit,
        ]);
    }

    /**
     * Too many wrong codes locked the phone. Distinct from RATE_LIMITED (resend
     * cooldown, quotas, route throttle) so the app can open the lock screen
     * with its countdown.
     */
    public static function otpLocked(int $retryAfterSeconds, int $attemptLimit): self
    {
        $retryAfterSeconds = max(1, $retryAfterSeconds);

        return new self('OTP_LOCKED', 'Too many incorrect codes. Try again later.', 429, [
            'retry_after_seconds' => $retryAfterSeconds,
            'locked_until' => now()->addSeconds($retryAfterSeconds)->toISOString(),
            'attempt_limit' => $attemptLimit,
        ], ['Retry-After' => (string) $retryAfterSeconds]);
    }

    /**
     * A new code was refused by the resend cooldown or a request quota
     * (screen «تجاوز حد الرموز»: «طلبت 3 رموز خلال ساعة. يمكنك طلب رمز جديد
     * بعد 12:45 دقيقة.»). Keeps the RATE_LIMITED code the app already
     * handles and says which limit applied. `limit` is null for the cooldown.
     *
     * @param  'resend_cooldown'|'phone_hourly'|'phone_daily'|'device_hourly'|'ip_hourly'  $scope
     */
    public static function otpRequestLimit(string $scope, ?int $limit, int $windowSeconds, int $retryAfterSeconds): self
    {
        $retryAfterSeconds = max(1, $retryAfterSeconds);

        return new self('RATE_LIMITED', 'Too many code requests. Try again later.', 429, [
            'scope' => $scope,
            'limit' => $limit,
            'window_seconds' => $windowSeconds,
            'retry_after_seconds' => $retryAfterSeconds,
            'available_at' => now()->addSeconds($retryAfterSeconds)->toISOString(),
        ], ['Retry-After' => (string) $retryAfterSeconds]);
    }

    /** Login is only for a phone that already completed registration. */
    public static function phoneNotRegistered(): self
    {
        return new self('PHONE_NOT_REGISTERED', 'This phone number is not registered. Register first.', 404);
    }

    /**
     * A suspended account is refused before an SMS is sent. The app opens
     * the suspended screen with the date and the public reason staff wrote
     * for the customer (null when none); the internal staff reason never
     * travels here.
     */
    public static function accountSuspended(?string $publicReason, mixed $suspendedAt): self
    {
        $at = $suspendedAt instanceof DateTimeInterface
            ? CarbonImmutable::parse($suspendedAt)->toISOString()
            : (is_string($suspendedAt) && $suspendedAt !== '' ? CarbonImmutable::parse($suspendedAt)->toISOString() : null);

        return new self('ACCOUNT_SUSPENDED', 'This account is suspended.', 403, [
            'suspended_at' => $at,
            'reason' => $publicReason,
        ]);
    }

    /** Deletion is irreversible; the phone stays reserved until it is released. */
    public static function accountDeletionPending(): self
    {
        return new self('ACCOUNT_DELETION_PENDING', 'This account is being deleted.', 403);
    }
}
