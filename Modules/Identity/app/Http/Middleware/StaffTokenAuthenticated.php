<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Application\Services\StaffTokens;
use Modules\Identity\Domain\Contracts\AuthenticationSettings;
use Modules\Identity\Domain\Exceptions\AccessTokenExpired;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin routes accept only a staff access token (ability "staff") sent as a
 * bearer token. A token past its expiry or idle longer than the configured
 * staff inactivity window is deleted and answered with 401 TOKEN_EXPIRED.
 */
final class StaffTokenAuthenticated
{
    public function __construct(private StaffTokens $tokens, private AuthenticationSettings $settings) {}

    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $token = $this->tokens->find($request, StaffTokens::ACCESS_ABILITY);
        if ($token === null) {
            throw new AuthenticationException(guards: ['staff']);
        }

        if ($this->tokens->hasExpired($token, (int) $this->settings->all()['staff_session_inactivity_seconds'])) {
            $token->delete();
            throw new AccessTokenExpired;
        }

        $staff = $token->tokenable;
        if (! $staff instanceof StaffUser || $staff->status !== 'active' || $staff->mfa_confirmed_at === null) {
            $token->delete();
            throw new AuthenticationException(guards: ['staff']);
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $staff->withAccessToken($token);

        $originalGuard = Auth::getDefaultDriver();
        Auth::shouldUse('staff');
        Auth::guard('staff')->setUser($staff);

        try {
            return $next($request);
        } finally {
            Auth::shouldUse($originalGuard);
        }
    }
}
