<?php

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a delivery-phase capability unreachable until its gate is opened in
 * `config('inside.features')`. A closed gate answers 404, so a future phase is
 * indistinguishable from a route that does not exist.
 */
final class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless((bool) config('inside.features.'.$feature, false), 404);

        return $next($request);
    }
}
