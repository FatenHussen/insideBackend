<?php

namespace Modules\Audit\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Modules\Audit\Http\Requests\ListAuditLogsRequest;
use Modules\Audit\Http\Resources\AuditLogResource;
use Modules\Audit\Infrastructure\Persistence\Models\AuditLog;

class AuditLogController extends Controller
{
    public function __invoke(ListAuditLogsRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = AuditLog::query()->orderByDesc('occurred_at')->orderByDesc('id');

        foreach (['event_type', 'actor_id', 'target_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['from'])) {
            $query->where('occurred_at', '>=', $filters['from'].' 00:00:00');
        }

        if (isset($filters['to'])) {
            $query->where('occurred_at', '<', Carbon::parse($filters['to'])->addDay()->startOfDay());
        }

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
