<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Corrects a commission amount (business decision 2026-12-22); the reason is kept in its history. */
class CommissionAdjustRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:'.DealRecordRequest::AMOUNT_PATTERN],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'currency' => ['prohibited'],
            'percentage' => ['prohibited'],
        ];
    }
}
