<?php

namespace Modules\AccessControl\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Shared\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AccessControl\Application\PermissionCatalog;
use Modules\AccessControl\Infrastructure\Persistence\Models\Permission;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

final class PermissionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = $request->user('staff');
        abort_unless($actor instanceof StaffUser && $actor->hasPermissionTo('permissions.view', 'staff'), 403);
        $permissions = Permission::query()->where('guard_name', 'staff')->whereIn('name', array_keys(PermissionCatalog::active()))
            ->orderBy('name')->get();

        $catalog = PermissionCatalog::active();
        $items = $permissions->map(fn (Permission $permission): array => [
            'id' => $permission->id, 'name' => $permission->name, 'guard_name' => $permission->guard_name,
            'module' => $catalog[$permission->name],
        ])->all();

        /**
         * The role editor presents permissions grouped by owning module, so the
         * grouping ships with the catalog instead of being rebuilt client-side.
         */
        $modules = collect($items)->groupBy('module')->map(
            fn ($group): array => $group->pluck('id')->all()
        )->sortKeys()->all();

        return ApiResponse::success($request, ['items' => $items, 'modules' => $modules]);
    }
}
