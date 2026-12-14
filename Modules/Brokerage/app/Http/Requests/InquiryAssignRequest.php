<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InquiryAssignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'staff_id' => ['required', 'uuid'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
