<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Staff password step. The account is identified by its username or by its
 * email address (the dashboard's login form asks for the email); both are
 * unique on staff_users. Exactly one of the two is accepted per request.
 */
class StaffLoginRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'username' => ['required_without:email', 'prohibits:email', 'string', 'max:100', 'regex:/^[a-zA-Z0-9_.-]+$/'],
            'email' => ['required_without:username', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:1024'],
        ];
    }

    public function authorize(): bool
    {
        return true;
    }

    /** The submitted identifier, lower-cased, whichever field carried it. */
    public function identifier(): string
    {
        return strtolower($this->filled('username') ? $this->string('username')->toString() : $this->string('email')->toString());
    }
}
