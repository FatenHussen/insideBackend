<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** UC-15: the seeker's "yes" / "no" to "still searching?". */
class ContinuationAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['still_searching' => ['required', 'boolean']];
    }
}
