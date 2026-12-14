<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Staff password step. "login" is the account's username or its email
 * address; both are unique on staff_users and matched case-insensitively.
 */
class StaffLoginRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }

    /** The submitted username or email, trimmed and lower-cased. */
    public function identifier(): string
    {
        return strtolower(trim($this->string('login')->toString()));
    }
}
