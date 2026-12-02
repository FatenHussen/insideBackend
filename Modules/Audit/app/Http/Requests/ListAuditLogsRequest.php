<?php

namespace Modules\Audit\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListAuditLogsRequest extends FormRequest
{
    /** Columns matched exactly; shared by the action log screen and its export. */
    public const EXACT_FILTERS = ['event_type', 'actor_id', 'target_type', 'target_id'];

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
            'event_type' => ['sometimes', 'string', 'max:120'],
            'actor_id' => ['sometimes', 'uuid'],
            'target_type' => ['sometimes', 'string', 'max:120'],
            'target_id' => ['sometimes', 'uuid'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
