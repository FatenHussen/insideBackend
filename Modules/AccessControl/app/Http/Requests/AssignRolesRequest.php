<?php

namespace Modules\AccessControl\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff')?->can('assignRoles', $this->route('staff')) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role_ids' => ['present', 'array', 'max:20'],
            'role_ids.*' => ['required', 'uuid', 'distinct', Rule::exists('roles', 'id')->where('guard_name', 'staff')],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
