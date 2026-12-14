<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** UC-37 step 5: the follow-up employee receiving the request. */
class AssignRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['staff_id' => ['required', 'uuid']];
    }
}
