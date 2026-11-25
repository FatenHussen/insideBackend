<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Identity\Domain\Contracts\AuthenticationSettings;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Symfony\Component\HttpFoundation\Response;

class StaffSessionAuthenticated
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('staff');
        $identity = $guard->user();
        $staff = $identity instanceof StaffUser ? StaffUser::find($identity->getAuthIdentifier()) : null;
        $lastActivity = $request->session()->get('staff.last_activity');
        $timeout = app(AuthenticationSettings::class)->all()['staff_session_inactivity_seconds'];

        if (! $staff || $staff->status !== 'active' || ! $staff->mfa_confirmed_at
            || $request->session()->get('staff.mfa_verified') !== true
            || $request->session()->get('staff.auth_version') !== $staff->auth_version
            || ! is_int($lastActivity) || now()->timestamp - $lastActivity >= $timeout) {
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw new AuthenticationException(guards: ['staff']);
        }

        $guard->setUser($staff);
        $request->session()->put('staff.last_activity', now()->timestamp);

        return $next($request);
    }
}
