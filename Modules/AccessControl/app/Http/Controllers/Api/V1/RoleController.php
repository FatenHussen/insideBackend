<?php

namespace Modules\AccessControl\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\AccessControl\Application\Services\RoleAdministration;
use Modules\AccessControl\Http\Requests\AssignPermissionsRequest;
use Modules\AccessControl\Http\Requests\ReasonRequest;
use Modules\AccessControl\Http\Requests\StoreRoleRequest;
use Modules\AccessControl\Http\Resources\RoleResource;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final class RoleController extends Controller
{
    public function __construct(private RoleAdministration $administration) {}

    public function index(Request $request): JsonResponse
    {
        Gate::forUser($this->actor($request))->authorize('viewAny', Role::class);
        $input = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);
        $page = Role::query()->where('guard_name', 'staff')->with('permissions')->withCount('users')
            ->orderBy('name')->paginate((int) ($input['per_page'] ?? 20));

        return ApiResponse::success($request, [
            'items' => RoleResource::collection($page->items())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $role = $this->administration->create($this->actor($request), $request->string('name')->toString(),
            $request->validated('permission_ids', []));

        return ApiResponse::success($request, ['role' => (new RoleResource($role))->resolve($request)], 201);
    }

    public function show(Request $request, Role $role): JsonResponse
    {
        Gate::forUser($this->actor($request))->authorize('view', $role);

        return ApiResponse::success($request, ['role' => (new RoleResource($role->load('permissions')->loadCount('users')))->resolve($request)]);
    }

    public function update(StoreRoleRequest $request, Role $role): JsonResponse
    {
        $role = $this->administration->rename($this->actor($request), $role, $request->string('name')->toString());

        return ApiResponse::success($request, ['role' => (new RoleResource($role))->resolve($request)]);
    }

    public function destroy(ReasonRequest $request, Role $role): JsonResponse
    {
        $this->administration->delete($this->actor($request), $role, $request->string('reason')->toString());

        return ApiResponse::success($request, ['deleted' => true]);
    }

    public function assignPermissions(AssignPermissionsRequest $request, Role $role): JsonResponse
    {
        $role = $this->administration->assignPermissions($this->actor($request), $role,
            $request->validated('permission_ids'), $request->string('reason')->toString());

        return ApiResponse::success($request, ['role' => (new RoleResource($role))->resolve($request)]);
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
