<?php

namespace Modules\Payments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Payments\Application\Services\PaymentSettlement;

/**
 * FR-PAY-01 AC-1: the gateway's server-to-server confirmation. The driver of
 * the method authenticates it; an unverifiable call is refused (400) and
 * changes nothing. A verified call is always acknowledged, duplicates
 * included, so the gateway stops retrying.
 */
final class PaymentCallbackController extends Controller
{
    public function __construct(private PaymentSettlement $settlement) {}

    public function handle(Request $request, string $method): JsonResponse
    {
        $result = $this->settlement->handleCallback($method, $request);

        return ApiResponse::success($request, ['received' => true, 'outcome' => $result['outcome']]);
    }
}
