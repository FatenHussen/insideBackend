<?php

namespace Modules\AccessControl\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\AccessControl\Application\Services\StaffAdministration;
use Modules\AccessControl\Http\Requests\AssignRolesRequest;
use Modules\AccessControl\Http\Requests\ReasonRequest;
use Modules\AccessControl\Http\Requests\StaffIndexRequest;
use Modules\AccessControl\Http\Requests\StoreStaffRequest;
use Modules\AccessControl\Http\Requests\UpdateStaffRequest;
use Modules\AccessControl\Http\Resources\StaffResource;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final class StaffController extends Controller
{
    public function __construct(private StaffAdministration $administration) {}

    public function index(StaffIndexRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = StaffUser::query()->with(['roles.permissions', 'permissions', 'invitations']);

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(fn ($query) => $query->where('username', 'like', $search)->orWhere('full_name', 'like', $search));
        }

        $page = $query->orderBy('username')->orderBy('id')->paginate((int) ($filters['per_page'] ?? 20));

        return ApiResponse::success($request, [
            'items' => StaffResource::collection($page->items())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function store(StoreStaffRequest $request): JsonResponse
    {
        $staff = $this->administration->create($this->actor($request), $request->validated());

        return ApiResponse::success($request, ['staff' => (new StaffResource($staff))->resolve($request)], 201);
    }

    public function show(Request $request, StaffUser $staff): JsonResponse
    {
        Gate::forUser($this->actor($request))->authorize('view', $staff);

        return ApiResponse::success($request, ['staff' => (new StaffResource($staff->load('roles.permissions', 'permissions', 'invitations')))->resolve($request)]);
    }

    /** UC-48: emails a new invitation link and revokes the previous one. */
    public function resendInvitation(Request $request, StaffUser $staff): JsonResponse
    {
        $staff = $this->administration->resendInvitation($this->actor($request), $staff);

        return ApiResponse::success($request, ['staff' => (new StaffResource($staff))->resolve($request)]);
    }

    public function update(UpdateStaffRequest $request, StaffUser $staff): JsonResponse
    {
        $staff = $this->administration->update($this->actor($request), $staff, $request->validated());

        return ApiResponse::success($request, ['staff' => (new StaffResource($staff))->resolve($request)]);
    }

    public function suspend(ReasonRequest $request, StaffUser $staff): JsonResponse
    {
        $staff = $this->administration->setStatus($this->actor($request), $staff, 'suspended', $request->string('reason')->toString());

        return ApiResponse::success($request, ['staff' => (new StaffResource($staff))->resolve($request)]);
    }

    public function reactivate(ReasonRequest $request, StaffUser $staff): JsonResponse
    {
        $staff = $this->administration->setStatus($this->actor($request), $staff, 'active', $request->string('reason')->toString());

        return ApiResponse::success($request, ['staff' => (new StaffResource($staff))->resolve($request)]);
    }

    public function assignRoles(AssignRolesRequest $request, StaffUser $staff): JsonResponse
    {
        $staff = $this->administration->assignRoles($this->actor($request), $staff,
            $request->validated('role_ids'), $request->string('reason')->toString());

        return ApiResponse::success($request, ['staff' => (new StaffResource($staff))->resolve($request)]);
    }

    public function revokeSessions(ReasonRequest $request, StaffUser $staff): JsonResponse
    {
        $staff = $this->administration->revokeSessions($this->actor($request), $staff, $request->string('reason')->toString());

        return ApiResponse::success($request, ['staff' => (new StaffResource($staff))->resolve($request)]);
    }

    public function resetMfa(ReasonRequest $request, StaffUser $staff): JsonResponse
    {
        $staff = $this->administration->resetMfa($this->actor($request), $staff, $request->string('reason')->toString());

        return ApiResponse::success($request, ['staff' => (new StaffResource($staff))->resolve($request)]);
    }

    private function actor(Request $request): StaffUser
    {
        $actor = $request->user('staff');

        if (! $actor instanceof StaffUser) {
            abort(401);
        }

        return $actor;
    }
}
