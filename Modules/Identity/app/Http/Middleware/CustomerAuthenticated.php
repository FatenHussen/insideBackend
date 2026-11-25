<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Symfony\Component\HttpFoundation\Response;

final class CustomerAuthenticated
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');
        if (! $user instanceof User) {
            throw new AuthenticationException;
        }
        $user->refresh();
        abort_unless($user->status === 'active', 403);
        $request->setUserResolver(fn (?string $guard = null) => $user);

        return $next($request);
    }
}
