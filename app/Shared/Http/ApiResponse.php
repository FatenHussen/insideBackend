<?php

namespace App\Shared\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ApiResponse
{
    public const REQUEST_ID = 'inside.request_id';

    /** @param array<string, mixed> $data */
    public static function success(Request $request, array $data, int $status = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => (object) $data,
            'meta' => ['request_id' => self::requestId($request)],
        ], $status);
    }

    /** @param array<string, mixed> $details */
    public static function error(Request $request, string $code, string $message, int $status, array $details = []): JsonResponse
    {
        $requestId = self::requestId($request);

        return response()->json([
            'success' => false,
            'error' => [
                'code' => $code,
                'message' => $message,
                'details' => (object) $details,
                'request_id' => $requestId,
            ],
        ], $status, ['X-Request-ID' => $requestId, 'Cache-Control' => 'no-store']);
    }

    public static function requestId(Request $request): string
    {
        $requestId = $request->attributes->get(self::REQUEST_ID);

        if (! is_string($requestId)) {
            $requestId = (string) Str::uuid();
            $request->attributes->set(self::REQUEST_ID, $requestId);
        }

        return $requestId;
    }
}
