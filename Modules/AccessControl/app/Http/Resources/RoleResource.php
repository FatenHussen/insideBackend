<?php

namespace Modules\AccessControl\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\AccessControl\Application\PermissionCatalog;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;

/** @mixin Role */
class RoleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $catalog = PermissionCatalog::active();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'guard_name' => $this->guard_name,
            /** Built-in roles cannot be renamed or deleted; the client disables those controls. */
            'is_built_in' => in_array($this->name, PermissionCatalog::builtInRoles(), true),
            /** A role can only be deleted with no assignments, so the count drives the client. */
            'staff_count' => $this->whenCounted('users'),
            'permissions' => $this->permissions->map(fn ($permission): array => [
                'id' => $permission->id,
                'name' => $permission->name,
                'module' => $catalog[$permission->name] ?? null,
            ])->all(),
        ];
    }
}
