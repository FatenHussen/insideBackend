<?php

namespace Modules\Identity\Application\Services;

use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Laravel\Sanctum\NewAccessToken;
use Modules\Identity\Infrastructure\Persistence\Models\PersonalAccessToken;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * Staff bearer tokens. The password step issues a five-minute challenge token
 * whose only ability is "mfa:pending"; completing MFA replaces it with an
 * access token whose only ability is "staff". Abilities are matched exactly,
 * so neither token can stand in for the other.
 */
final class StaffTokens
{
    public const ACCESS_ABILITY = 'staff';

    public const CHALLENGE_ABILITY = 'mfa:pending';

    public const ACCESS_NAME = 'staff-dashboard';

    public const CHALLENGE_NAME = 'staff-mfa-challenge';

    public const CHALLENGE_TTL = 300;

    /** The request's bearer token when it belongs to a staff user and carries the ability. */
    public function find(Request $request, string $ability): ?PersonalAccessToken
    {
        $plainText = $request->bearerToken();
        if ($plainText === null || $plainText === '') {
            return null;
        }

        $token = PersonalAccessToken::findToken($plainText);
        if (! $token instanceof PersonalAccessToken || ! $token->tokenable instanceof StaffUser
            || ! in_array($ability, $token->abilities ?? [], true)) {
            return null;
        }

        return $token;
    }

    /** Replaces any earlier challenge so only the latest password step can complete MFA. */
    public function issueChallenge(StaffUser $staff): NewAccessToken
    {
        $staff->tokens()->where('name', self::CHALLENGE_NAME)->delete();

        return $staff->createToken(self::CHALLENGE_NAME, [self::CHALLENGE_ABILITY], now()->addSeconds(self::CHALLENGE_TTL));
    }

    public function issueAccess(StaffUser $staff): NewAccessToken
    {
        return $staff->createToken(self::ACCESS_NAME, [self::ACCESS_ABILITY], now()->addMinutes((int) config('sanctum.staff_token_ttl_minutes')));
    }

    /** ISO-8601 expiry of a freshly issued token, as returned to the client. */
    public static function expiresAt(NewAccessToken $token): ?string
    {
        $expiresAt = $token->accessToken->getAttribute('expires_at');

        return $expiresAt instanceof CarbonInterface ? $expiresAt->toIso8601String() : null;
    }

    /** True once the token passed its expiry or, when given, its inactivity window. */
    public function hasExpired(PersonalAccessToken $token, ?int $inactivitySeconds = null): bool
    {
        if ($token->expires_at !== null && $token->expires_at->isPast()) {
            return true;
        }
        if ($inactivitySeconds === null) {
            return false;
        }
        $lastActivity = $token->last_used_at ?? $token->created_at;

        return $lastActivity === null || now()->timestamp - $lastActivity->timestamp >= $inactivitySeconds;
    }
}
