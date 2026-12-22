<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * UC-39 step 6: offline collection with its date and a note on the method.
 * Without `amount` the whole remaining balance is collected; with it, one
 * instalment (business decision 2026-12-22).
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
            'amount' => ['sometimes', 'string', 'regex:'.DealRecordRequest::AMOUNT_PATTERN],
        ];
    }
}
