<?php

namespace Modules\Identity\Http\Middleware;

use Carbon\CarbonInterface;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Modules\Identity\Application\Actions\CustomerIdentity;
use Modules\Identity\Infrastructure\Persistence\Models\PersonalAccessToken;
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
        $token = $user->currentAccessToken();
        $user->refresh();
        app(CustomerIdentity::class)->assertAccountCanAuthenticate($user);
        $request->setUserResolver(fn (?string $guard = null) => $user);
        // Sanctum is configured for bearer tokens only, so this is always a stored token.
        $this->slide($token);

        return $next($request);
    }

    /**
     * FR-AUTH-02 AC-6: a device stays signed in until it signs out or the
     * account is deleted. The token's lifetime restarts on use, at most once a
     * day, so only a device left unused for the whole lifetime is signed out.
     */
    private function slide(PersonalAccessToken $token): void
    {
        // Sanctum::actingAs in tests hands over an unsaved mock token: leave it alone.
        if (! $token->exists || ! $token->expires_at instanceof CarbonInterface) {
            return;
        }
        $lifetime = now()->addDays((int) config('sanctum.customer_token_ttl_days'));
        if ($token->expires_at->lessThan($lifetime->copy()->subDay())) {
            $token->forceFill(['expires_at' => $lifetime])->save();
        }
    }
}
