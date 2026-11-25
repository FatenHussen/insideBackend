<?php

namespace App\Shared\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HealthController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return ApiResponse::success($request, [
            'status' => 'ok',
            'service' => 'inside-backend',
            'api_version' => 'v1',
        ])->header('Cache-Control', 'no-store');
    }
}
