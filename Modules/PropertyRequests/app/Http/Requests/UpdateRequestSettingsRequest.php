<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\PropertyRequests\Application\Services\RequestSettings;

/** Typed, bounded update of the matching budget margin (FR-REQ-04 AC-1). */
class UpdateRequestSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $margin = RequestSettings::SCHEMA['match_budget_margin_percent'];

        return [
            'match_budget_margin_percent' => ['required', 'integer', 'between:'.$margin['min'].','.$margin['max']],
        ];
    }
}
