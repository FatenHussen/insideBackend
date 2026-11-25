<?php

namespace Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Database\DatabaseManager;
use Illuminate\Http\Request;
use Illuminate\Session\DatabaseSessionHandler;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class StaffSessionStorage
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/v1/admin', 'api/v1/admin/*', 'sanctum/csrf-cookie')) {
            return $next($request);
        }

        $originalTable = config('session.table');
        $originalCookie = config('session.cookie');
        $originalGuard = Auth::getDefaultDriver();
        config(['session.table' => 'staff_sessions', 'session.cookie' => 'inside_staff_session']);
        Auth::shouldUse('staff');
        $store = app(SessionManager::class)->driver();
        $originalName = $store->getName();
        $originalHandler = $store->getHandler();
        $store->setName('inside_staff_session');

        if (config('session.driver') === 'database') {
            $store->setHandler(new DatabaseSessionHandler(
                app(DatabaseManager::class)->connection(config('session.connection')),
                'staff_sessions',
                (int) config('session.lifetime'),
                app(),
            ));
        }

        try {
            return $next($request);
        } finally {
            config(['session.table' => $originalTable, 'session.cookie' => $originalCookie]);
            $store->setName($originalName);
            $store->setHandler($originalHandler);
            Auth::shouldUse($originalGuard);
        }
    }
}
