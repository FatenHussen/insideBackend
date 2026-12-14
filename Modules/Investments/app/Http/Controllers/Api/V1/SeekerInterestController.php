<?php

namespace Modules\Investments\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Investments\Application\Services\InterestRegistry;
use Modules\Investments\Http\Requests\InterestRequest;
use Modules\Investments\Http\Resources\SeekerInterestResource;
use Modules\Investments\Infrastructure\Persistence\Models\Interest;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;

/**
 * FR-INV-05 / UC-34: a signed-in seeker registers interest in a published
 * opportunity after acknowledging the disclaimer (AC-1, AC-2). Registering
 * again returns the existing registration (UC-34 ر1). No payment path exists.
 */
final class SeekerInterestController extends Controller
{
    use ResolvesInvestmentActors;

    public function __construct(private InterestRegistry $interests) {}

    public function store(InterestRequest $request, string $opportunity): JsonResponse
    {
        $seeker = $this->customer($request);
        $record = $this->published($opportunity);
        $data = $request->validated();
        $amount = isset($data['expected_amount']) ? (string) $data['expected_amount'] : null;

        $result = $this->interests->register($record, $seeker, $amount, array_key_exists('expected_amount', $data), $data['disclaimer_version_id']);

        return ApiResponse::success($request, [
            'interest' => (new SeekerInterestResource($result['interest']->refresh()))->resolve($request),
            'created' => $result['created'],
        ], $result['created'] ? 201 : 200);
    }

    public function show(Request $request, string $opportunity): JsonResponse
    {
        $seeker = $this->customer($request);
        $interest = Interest::query()->where('opportunity_id', $opportunity)->where('user_id', $seeker->id)->first();

        return ApiResponse::success($request, ['interest' => $interest === null ? null : (new SeekerInterestResource($interest))->resolve($request)]);
    }

    public function index(Request $request): JsonResponse
    {
        $seeker = $this->customer($request);
        $page = Interest::query()->where('user_id', $seeker->id)->latest('created_at')->orderBy('id')->paginate(20);

        return ApiResponse::success($request, [
            'items' => SeekerInterestResource::collection($page->getCollection())->resolve($request),
            'pagination' => $this->pagination($page),
        ]);
    }

    private function published(string $opportunityId): Opportunity
    {
        $opportunity = Opportunity::query()->where('status', Opportunity::STATUS_PUBLISHED)->find($opportunityId);
        abort_if($opportunity === null, 404);

        return $opportunity;
    }
}
