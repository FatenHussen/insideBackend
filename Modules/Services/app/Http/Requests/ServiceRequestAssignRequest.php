<?php

namespace Modules\Services\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** FR-ADM-08 AC-1: the staff member who will handle the request. */
class ServiceRequestAssignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'staff_id' => ['required', 'uuid', 'exists:staff_users,id'],
        ];
    }
}
