<?php

namespace Modules\AccessControl\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

class UpdateStaffRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $values = [];
        foreach (['username', 'email'] as $key) {
            if (is_string($this->input($key))) {
                $values[$key] = strtolower(trim($this->input($key)));
            }
        }
        $this->merge($values);
    }

    public function authorize(): bool
    {
        return $this->user('staff')?->can('update', $this->route('staff')) === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $target = $this->route('staff');
        $id = $target instanceof StaffUser ? $target->getKey() : null;

        return [
            'username' => ['sometimes', 'required', 'string', 'min:3', 'max:100', 'regex:/^[a-zA-Z0-9_.-]+$/', Rule::unique('staff_users', 'username')->ignore($id)],
            'full_name' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:254', Rule::unique('staff_users', 'email')->ignore($id)],
            'password' => ['prohibited'],
            'roles' => ['prohibited'],
            'role_ids' => ['prohibited'],
            'permissions' => ['prohibited'],
            'status' => ['prohibited'],
            'auth_version' => ['prohibited'],
            'mfa_secret' => ['prohibited'],
        ];
    }
}
