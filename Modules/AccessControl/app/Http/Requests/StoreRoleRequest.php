<?php

namespace Modules\AccessControl\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\AccessControl\Infrastructure\Persistence\Models\Role;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $role = $this->route('role');

        if ($role instanceof Role) {
            return $this->user('staff')?->can('update', $role) === true;
        }

        /**
         * Creating a role together with its permissions is one authority
         * change, so it needs the permission-assignment grant up front rather
         * than only the create grant. The resource policy still re-checks the
         * subset rule against the persisted role inside the service.
         */
        $actor = $this->user('staff');

        return $actor?->can('create', Role::class) === true
            && (! $this->filled('permission_ids') || $actor->hasPermissionTo('permissions.assign', 'staff'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $role = $this->route('role');
        $updating = $role instanceof Role;

        return [
            'name' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('roles', 'name')->where('guard_name', 'staff')->ignore($updating ? $role->getKey() : null)],
            'guard_name' => ['prohibited'],
            'permissions' => ['prohibited'],
            /**
             * A rename never changes authority; only creation may carry an
             * initial permission set, audited as its own authority change.
             */
            'permission_ids' => [$updating ? 'prohibited' : 'sometimes', 'array', 'max:100'],
            'permission_ids.*' => ['required', 'uuid', 'distinct', Rule::exists('permissions', 'id')->where('guard_name', 'staff')],
        ];
    }
}
