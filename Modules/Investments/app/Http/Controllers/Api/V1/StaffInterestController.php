<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Investments\Application\Services\InterestRegistry;
use Modules\Investments\Http\Resources\StaffInterestResource;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * FR-ADM-14 / UC-51 step 4: INSIDE follows up registrations of interest.
 * Listing (masked numbers) and export need investment_interests.export; a
 * single number reveal also needs sensitive_data.reveal. Every export and
 * reveal is written to the access log and the action log (AC-2, BR-34).
 */
final class StaffInterestController extends Controller
{
    use ResolvesInvestmentActors;

    public function __construct(private InterestRegistry $interests) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'opportunity_id' => ['sometimes', 'uuid'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $page = Interest::query()
            ->when(isset($filters['opportunity_id']), fn ($query) => $query->where('opportunity_id', $filters['opportunity_id']))
            ->latest('created_at')->orderBy('id')->paginate(PageSize::from($request, 25));

        return ApiResponse::success($request, [
            'items' => StaffInterestResource::collection($page->getCollection())->resolve($request),
            'pagination' => $this->pagination($page),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $data = $request->validate([
            'opportunity_id' => ['required', 'uuid'],
            'purpose' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $opportunity = Opportunity::query()->findOrFail($data['opportunity_id']);

        return $this->interests->export($this->staff($request), $opportunity, $data['purpose']);
    }

    public function revealPhone(Request $request, Interest $interest): JsonResponse
    {
        $data = $request->validate(['purpose' => ['required', 'string', 'min:3', 'max:500']]);

        return ApiResponse::success($request, ['phone' => $this->interests->revealPhone($this->staff($request), $interest, $data['purpose'])]);
    }
}
