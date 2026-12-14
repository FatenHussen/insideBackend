<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Investments\Application\Services\InvestmentDisclaimer;
use Modules\Investments\Infrastructure\Persistence\Models\DisclaimerVersion;

/**
 * FR-INV-06 AC-1: the disclaimer is managed from the dashboard in Arabic and
 * English (investment_disclaimer.manage). Each change publishes a new
 * immutable version; there is no edit or delete route.
 */
final class StaffDisclaimerController extends Controller
{
    use ResolvesInvestmentActors;

    public function __construct(private InvestmentDisclaimer $disclaimer) {}

    public function index(Request $request): JsonResponse
    {
        $versions = DisclaimerVersion::query()->orderByDesc('version_number')->get();
        $current = $versions->first();

        return ApiResponse::success($request, [
            'current_version_id' => $current?->id,
            'items' => $versions->map(fn (DisclaimerVersion $version): array => (array) InvestmentDisclaimer::payload($version) + ['published_by' => $version->published_by])->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'body_ar' => ['required', 'string', 'min:10', 'max:5000'],
            'body_en' => ['required', 'string', 'min:10', 'max:5000'],
        ]);
        $version = $this->disclaimer->publish($this->staff($request), $data['body_ar'], $data['body_en']);

        return ApiResponse::success($request, ['disclaimer' => InvestmentDisclaimer::payload($version)], 201);
    }
}
