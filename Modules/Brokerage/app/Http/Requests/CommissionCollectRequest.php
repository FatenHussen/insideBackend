<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * UC-39 step 6: offline collection with its date and a note on the method.
 * Partial collection is not supported, so no amount is accepted.
 */
class CommissionCollectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'collected_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method_note' => ['required', 'string', 'min:3', 'max:500'],
            'amount' => ['prohibited'],
        ];
    }
}
