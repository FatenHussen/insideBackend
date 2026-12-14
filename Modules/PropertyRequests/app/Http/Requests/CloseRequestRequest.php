<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/** FR-REQ-03 AC-4 / UC-38 step 7: closing requires one of the three reasons. */
class CloseRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', Rule::in(PropertyRequest::USER_CLOSURE_REASONS)],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
