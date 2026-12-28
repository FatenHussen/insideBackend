<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A staff action on a customer record carries a stated reason, or for a phone
 * reveal a stated purpose, which is stored with the audit or access record.
 */
class StaffCustomerActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $field = $this->routeIs('api.v1.admin.customers.phone.reveal') ? 'purpose' : 'reason';

        $rules = [
            $field => ['required', 'string', 'min:3', $field === 'purpose' ? 'max:500' : 'max:1000'],
            'status' => ['prohibited'],
        ];
        if ($this->routeIs('api.v1.admin.customers.suspend')) {
            // Shown to the customer; `reason` stays the internal staff note.
            $rules['public_reason'] = ['sometimes', 'nullable', 'string', 'min:3', 'max:500'];
        }

        return $rules;
    }
}
