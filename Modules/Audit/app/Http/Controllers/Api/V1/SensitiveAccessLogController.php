<?php

namespace Modules\Audit\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Audit\Application\Services\AuditLogFilter;
use Modules\Audit\Http\Requests\ListSensitiveAccessLogsRequest;
use Modules\Audit\Http\Resources\SensitiveAccessLogResource;
use Modules\Audit\Infrastructure\Persistence\Models\SensitiveAccessLog;

/**
 * UC-48 step 4 / FR-ADM-12 AC-2: the read-only access log shows who looked at
 * which number or document and when.
 */
class SensitiveAccessLogController extends Controller
{
    public function __construct(private AuditLogFilter $filter) {}

    public function __invoke(ListSensitiveAccessLogsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $logs = $this->filter->apply(SensitiveAccessLog::query(), $filters, ListSensitiveAccessLogsRequest::EXACT_FILTERS)
            ->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();

        return response()->json([
            'success' => true,
            'data' => SensitiveAccessLogResource::collection($logs->getCollection())->resolve($request),
            'meta' => [
                'request_id' => ApiResponse::requestId($request),
                'pagination' => [
                    'current_page' => $logs->currentPage(),
                    'per_page' => $logs->perPage(),
                    'total' => $logs->total(),
                    'last_page' => $logs->lastPage(),
                ],
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
