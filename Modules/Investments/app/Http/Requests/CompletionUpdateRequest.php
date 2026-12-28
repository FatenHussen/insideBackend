<?php

namespace Modules\Investments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * SRS R05 «تحديث نسبة الاكتمال»: the new completion percentage of a published
 * opportunity and an optional note for the reviewer.
 */
class CompletionUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'completion_percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'min:3', 'max:2000'],
            'status' => ['prohibited'],
        ];
    }
}
