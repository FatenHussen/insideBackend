<?php

namespace Modules\Audit\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * UC-48 step 4: the access log is filtered by who looked, at which record and
 * field, and when.
 */
class ListSensitiveAccessLogsRequest extends FormRequest
{
    public const EXACT_FILTERS = ['actor_id', 'target_type', 'target_id', 'field'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'actor_id' => ['sometimes', 'uuid'],
            'target_type' => ['sometimes', 'string', 'max:120'],
            'target_id' => ['sometimes', 'uuid'],
            'field' => ['sometimes', 'string', 'max:120'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
