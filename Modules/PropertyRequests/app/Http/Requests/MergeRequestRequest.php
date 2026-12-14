<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** UC-37 A2: the request this pending duplicate is merged into. */
class MergeRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['target_request_id' => ['required', 'uuid']];
    }
}
