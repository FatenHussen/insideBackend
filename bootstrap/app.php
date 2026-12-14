<?php

use App\Shared\Http\ApiExceptionResponse;
use App\Shared\Http\Middleware\AssignRequestId;
use App\Shared\Http\Middleware\EnsureFeatureEnabled;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Modules\Identity\Http\Middleware\CustomerAuthenticated;
use Modules\Identity\Http\Middleware\StaffSessionAuthenticated;
use Modules\Identity\Http\Middleware\StaffSessionStorage;
use Spatie\Permission\Middleware\PermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend([AssignRequestId::class, StaffSessionStorage::class]);
        $middleware->redirectGuestsTo(fn (): null => null);
        $middleware->alias([
            'staff.auth' => StaffSessionAuthenticated::class,
            'customer.auth' => CustomerAuthenticated::class,
            'permission' => PermissionMiddleware::class,
            'feature' => EnsureFeatureEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*') || $request->expectsJson(),
        );
        $exceptions->dontFlash(['otp', 'otp_code', 'mfa_code', 'mfa_secret', 'recovery_code', 'token']);
        $exceptions->respond(new ApiExceptionResponse);
    })->create();
