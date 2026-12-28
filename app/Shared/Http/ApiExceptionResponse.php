<?php

namespace App\Shared\Http;

use App\Shared\Contracts\BusinessRuleViolation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class ApiExceptionResponse
{
    public function __invoke(Response $response, Throwable $exception, Request $request): Response
    {
        if (! $request->is('api', 'api/*')) {
            return $response;
        }

        /**
         * A domain rule violation carries its own documented stable code, safe
         * message and status, so it is rendered directly instead of collapsing
         * into a generic 500.
         */
        if ($exception instanceof BusinessRuleViolation) {
            // A violation may expose curated, client-safe details (e.g. a limit).
            $details = method_exists($exception, 'details') ? $exception->details() : [];

            $error = ApiResponse::error($request, $exception->errorCode(), $exception->safeMessage(), $exception->httpStatus(), is_array($details) ? $details : []);
            // ...and headers that belong to it, such as Retry-After on a lock.
            $headers = method_exists($exception, 'headers') ? $exception->headers() : [];
            foreach (is_array($headers) ? $headers : [] as $name => $value) {
                $error->headers->set((string) $name, $value);
            }

            return $error;
        }

        $status = $response->getStatusCode();
        [$code, $message] = match ($status) {
            400 => ['BAD_REQUEST', 'Bad request'],
            401 => ['UNAUTHENTICATED', 'Authentication required'],
            403 => ['FORBIDDEN', 'Access denied'],
            404 => ['NOT_FOUND', 'Resource not found'],
            405 => ['METHOD_NOT_ALLOWED', 'Method not allowed'],
            419 => ['CSRF_TOKEN_MISMATCH', 'CSRF token mismatch'],
            422 => ['VALIDATION_ERROR', 'Validation failed'],
            429 => ['RATE_LIMITED', 'Too many requests'],
            503 => ['SERVICE_UNAVAILABLE', 'Service unavailable'],
            default => $status >= 500
                ? ['INTERNAL_ERROR', 'An internal error occurred']
                : ['HTTP_ERROR', 'Request failed'],
        };

        $error = ApiResponse::error(
            $request,
            $code,
            $message,
            $status,
            $exception instanceof ValidationException ? $exception->errors() : [],
        );

        foreach (['Allow', 'Retry-After', 'WWW-Authenticate'] as $header) {
            if ($response->headers->has($header)) {
                $error->headers->set($header, $response->headers->all($header));
            }
        }

        return $error;
    }
}
