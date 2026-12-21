<?php

namespace Modules\Services\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Services\Application\Services\ServiceRequestAccess;
use Modules\Services\Application\Services\ServiceRequestWorkflow;
use Modules\Services\Domain\ServiceRequestStatus;
use Modules\Services\Http\Requests\ServiceRequestAssignRequest;
use Modules\Services\Http\Requests\ServiceRequestNoteRequest;
use Modules\Services\Http\Requests\ServiceRequestRescheduleRequest;
use Modules\Services\Http\Requests\ServiceRequestRevealRequest;
use Modules\Services\Http\Requests\ServiceRequestStatusRequest;
use Modules\Services\Http\Resources\ServiceRequestNoteResource;
use Modules\Services\Http\Resources\StaffServiceRequestResource;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;

/**
 * FR-ADM-08 / UC-44: the support queue of service requests. Every read and
 * action applies the record scope in {@see ServiceRequestAccess}.
 */
final class StaffServiceRequestController extends Controller
{
    public function __construct(private ServiceRequestAccess $access, private ServiceRequestWorkflow $workflow) {}

    /**
     * `assigned` accepts `me`, `unassigned`, or a staff id; filtering by
     * another staff member only narrows what the caller may already see.
     */
    public function index(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(ServiceRequestStatus::values())],
            'assigned' => ['sometimes', 'string', 'regex:/^(me|unassigned|[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})$/'],
            'service_type_id' => ['sometimes', 'uuid'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = $this->access->scopeVisibleTo(ServiceRequest::query(), $staff)
            ->with(['serviceType', 'region', 'requester', 'assignee'])
            ->latest('created_at')->orderByDesc('id');

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['service_type_id'])) {
            $query->where('service_type_id', $filters['service_type_id']);
        }

        if (isset($filters['assigned'])) {
            match (true) {
                $filters['assigned'] === 'me' => $query->where('assigned_staff_id', $staff->id),
                $filters['assigned'] === 'unassigned' => $query->whereNull('assigned_staff_id'),
                default => $query->where('assigned_staff_id', $filters['assigned']),
            };
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 20));

        return ApiResponse::success($request, [
            'items' => StaffServiceRequestResource::collection($page->items())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        abort_unless($this->access->canView($this->staff($request), $serviceRequest), 404);

        return ApiResponse::success($request, ['service_request' => $this->present($request, $serviceRequest)]);
    }

    public function claim(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $claimed = $this->workflow->claim($this->staff($request), $serviceRequest);

        return ApiResponse::success($request, ['service_request' => $this->present($request, $claimed)]);
    }

    public function assign(ServiceRequestAssignRequest $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $assignee = StaffUser::query()->findOrFail($request->string('staff_id')->toString());
        $assigned = $this->workflow->assign($this->staff($request), $serviceRequest, $assignee);

        return ApiResponse::success($request, ['service_request' => $this->present($request, $assigned)]);
    }

    public function changeStatus(ServiceRequestStatusRequest $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $note = $request->validated('note');
        $changed = $this->workflow->changeStatus($this->staff($request), $serviceRequest, $request->targetStatus(), is_string($note) ? $note : null,
            $request->scheduledAt());

        return ApiResponse::success($request, ['service_request' => $this->present($request, $changed)]);
    }

    /** Moves the appointment of a scheduled request (business decision 2026-12-21). */
    public function reschedule(ServiceRequestRescheduleRequest $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $changed = $this->workflow->reschedule($this->staff($request), $serviceRequest, $request->scheduledAt(), $request->string('reason')->toString());

        return ApiResponse::success($request, ['service_request' => $this->present($request, $changed)]);
    }

    public function addNote(ServiceRequestNoteRequest $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $note = $this->workflow->addNote($this->staff($request), $serviceRequest, $request->string('body')->toString());

        return ApiResponse::success($request, ['note' => (new ServiceRequestNoteResource($note))->resolve($request)], 201);
    }

    public function revealPhone(ServiceRequestRevealRequest $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $phone = $this->workflow->revealRequesterPhone($this->staff($request), $serviceRequest, $request->string('purpose')->toString());

        return ApiResponse::success($request, ['service_request_id' => $serviceRequest->id, 'phone' => $phone])
            ->header('Cache-Control', 'no-store');
    }

    /** @return array<string, mixed> */
    private function present(Request $request, ServiceRequest $serviceRequest): array
    {
        $serviceRequest->refresh()->load(['serviceType', 'region', 'requester', 'assignee', 'history', 'notes']);

        return (new StaffServiceRequestResource($serviceRequest))->resolve($request);
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
