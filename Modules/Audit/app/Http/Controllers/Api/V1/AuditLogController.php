<?php

namespace Modules\Audit\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Audit\Application\Services\AuditLogFilter;
use Modules\Audit\Http\Requests\ListAuditLogsRequest;
use Modules\Audit\Http\Resources\AuditLogResource;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;

class AuditLogController extends Controller
{
    public function __construct(private AuditLogFilter $filter) {}

    public function __invoke(ListAuditLogsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = $this->filter->apply(AuditLog::query(), $filters, ListAuditLogsRequest::EXACT_FILTERS);
        $logs = $query->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();

        return response()->json([
            'success' => true,
            'data' => AuditLogResource::collection($logs->getCollection())->resolve($request),
            'meta' => [
                'request_id' => ApiResponse::requestId($request),
                'pagination' => [
                    'current_page' => $logs->currentPage(),
                    'per_page' => $logs->perPage(),
                    'total' => $logs->total(),
                    'last_page' => $logs->lastPage(),
                ],
            ],
        ]);
    }
}
