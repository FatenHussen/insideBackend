<?php

namespace Modules\Settings\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Settings\Application\Services\ExchangeRateLookup;
use Modules\Settings\Infrastructure\Persistence\Models\ExchangeRate;

/**
 * The rates in force, for the app's approximate price display. Anonymous and
 * read-only; the reason and author of each rate stay on the admin side.
 */
final class PublicExchangeRateController extends Controller
{
    public function __construct(private ExchangeRateLookup $rates) {}

    public function current(Request $request): JsonResponse
    {
        return ApiResponse::success($request, [
            'rates' => $this->rates->current()->map(fn (ExchangeRate $rate): array => [
                'base_currency' => $rate->base_currency,
                'quote_currency' => $rate->quote_currency,
                'rate' => $rate->rate,
                'effective_at' => $rate->effective_at->toISOString(),
            ])->values()->all(),
        ]);
    }
}
