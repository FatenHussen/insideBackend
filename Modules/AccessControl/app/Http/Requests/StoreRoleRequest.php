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

        return $role instanceof Role
            ? $this->user('staff')?->can('update', $role) === true
            : $this->user('staff')?->can('create', Role::class) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $role = $this->route('role');

        return [
            'name' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/', Rule::unique('roles', 'name')->where('guard_name', 'staff')->ignore($role instanceof Role ? $role->getKey() : null)],
            'guard_name' => ['prohibited'],
            'permissions' => ['prohibited'],
            'permission_ids' => ['prohibited'],
        ];
    }
}
