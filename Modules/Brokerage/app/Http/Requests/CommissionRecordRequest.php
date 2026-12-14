<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageDeal;

/**
 * UC-39 step 5: the commission amount is entered by the employee. No
 * percentage is accepted or computed, and the status always starts due.
 */
class CommissionRecordRequest extends FormRequest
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
            'currency' => ['required', 'string', Rule::in(BrokerageDeal::CURRENCIES)],
            'percentage' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
