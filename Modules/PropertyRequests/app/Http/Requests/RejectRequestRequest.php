<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/** UC-37 A1: a rejection always carries a reason; "other" needs a note. */
class RejectRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'reason_code' => ['required', 'string', Rule::in(PropertyRequest::REJECTION_REASONS)],
            'note' => ['required_if:reason_code,other', 'nullable', 'string', 'max:500'],
        ];
    }
}
