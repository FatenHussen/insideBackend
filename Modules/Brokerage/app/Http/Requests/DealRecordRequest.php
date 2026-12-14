<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageDeal;

/**
 * UC-39 step 4. The value is an exact positive decimal string (up to 16
 * integer and 4 fractional digits) so it is never rounded through a float.
 * The responsible employee and terms version are derived, not supplied.
 */
class DealRecordRequest extends FormRequest
{
    public const AMOUNT_PATTERN = '/^(?=.*[1-9])\d{1,16}(\.\d{1,4})?$/';

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'deal_value' => ['required', 'string', 'regex:'.self::AMOUNT_PATTERN],
            'currency' => ['required', 'string', Rule::in(BrokerageDeal::CURRENCIES)],
            'deal_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:2000'],
            'terms_version_id' => ['prohibited'],
            'responsible_staff_id' => ['prohibited'],
            'commission_percentage' => ['prohibited'],
        ];
    }
}
