<?php

namespace Modules\AccessControl\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

class StoreStaffRequest extends FormRequest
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
        return $this->user('staff')?->can('create', StaffUser::class) === true;
    }

    /**
     * UC-48: without a password the member is invited by email to set one,
     * so the email address becomes required.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[a-zA-Z0-9_.-]+$/', Rule::unique('staff_users', 'username')],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required_without:password', 'nullable', 'email:rfc', 'max:254', Rule::unique('staff_users', 'email')],
            'password' => ['nullable', 'string', 'max:128', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols()],
            'roles' => ['prohibited'],
            'role_ids' => ['prohibited'],
            'permissions' => ['prohibited'],
            'status' => ['prohibited'],
            'auth_version' => ['prohibited'],
            'mfa_secret' => ['prohibited'],
        ];
    }
}
