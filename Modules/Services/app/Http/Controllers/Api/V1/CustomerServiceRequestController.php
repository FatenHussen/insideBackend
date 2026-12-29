<?php

namespace Modules\Services\Http\Controllers\Api\V1;

use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Services\Application\Services\ServiceRequestWorkflow;
use Modules\Services\Domain\ServiceRequestStatus;
use Modules\Services\Http\Requests\ServiceRequestCancelRequest;
use Modules\Services\Http\Requests\ServiceRequestStoreRequest;
use Modules\Services\Http\Resources\CustomerServiceRequestResource;
use Modules\Services\Infrastructure\Persistence\Models\ServiceRequest;

/**
 * UC-16: a signed-in customer requests a value-added service and follows its
 * status. Another customer's request is indistinguishable from a missing one.
 */
final class CustomerServiceRequestController extends Controller
{
    public function __construct(private ServiceRequestWorkflow $workflow) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(ServiceRequestStatus::values())],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = ServiceRequest::query()->with(['serviceType', 'region', 'listing'])
            ->where('requester_user_id', $customer->id)->latest('created_at')->orderByDesc('id');

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $page = $query->paginate((int) ($filters['per_page'] ?? 20));

        return ApiResponse::success($request, [
            'items' => CustomerServiceRequestResource::collection($page->items())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function store(ServiceRequestStoreRequest $request): JsonResponse
    {
        /** @var array{service_type_id: string, listing_id?: string|null, region_id: string, note?: string|null, preferred_contact_time?: string|null} $data */
        $data = $request->validated();
        $serviceRequest = $this->workflow->submit($this->customer($request), $data);

        return ApiResponse::success($request, ['service_request' => $this->present($request, $serviceRequest)], 201);
    }

    public function show(Request $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $this->ensureOwner($request, $serviceRequest);

        return ApiResponse::success($request, ['service_request' => $this->present($request, $serviceRequest)]);
    }

    public function cancel(ServiceRequestCancelRequest $request, ServiceRequest $serviceRequest): JsonResponse
    {
        $this->ensureOwner($request, $serviceRequest);
        $reason = $request->validated('reason');
        $cancelled = $this->workflow->cancelByCustomer($this->customer($request), $serviceRequest, is_string($reason) ? $reason : null);

        return ApiResponse::success($request, ['service_request' => $this->present($request, $cancelled)]);
    }

    /** @return array<string, mixed> */
    private function present(Request $request, ServiceRequest $serviceRequest): array
    {
        $serviceRequest->refresh()->load(['serviceType', 'region', 'listing', 'history']);

        return (new CustomerServiceRequestResource($serviceRequest))->resolve($request);
    }

    private function ensureOwner(Request $request, ServiceRequest $serviceRequest): void
    {
        abort_unless($serviceRequest->requester_user_id === $this->customer($request)->id, 404);
    }

    private function customer(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
