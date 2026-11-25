<?php

namespace Modules\AccessControl\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignPermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff')?->can('assignPermissions', $this->route('role')) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'permission_ids' => ['present', 'array', 'max:100'],
            'permission_ids.*' => ['required', 'uuid', 'distinct', Rule::exists('permissions', 'id')->where('guard_name', 'staff')],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
