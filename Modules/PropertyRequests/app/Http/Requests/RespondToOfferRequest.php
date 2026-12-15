<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequestOffer;

/**
 * FR-REQ-05 AC-2/3: "want viewing", or "not suitable" with an optional reason
 * code from the fixed list and an optional free-text reason.
 */
class RespondToOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'response' => ['required', 'string', Rule::in(PropertyRequestOffer::RESPONSES)],
            'reason_code' => ['sometimes', 'nullable', 'string', Rule::in(PropertyRequestOffer::RESPONSE_REASON_CODES),
                'prohibited_unless:response,'.PropertyRequestOffer::RESPONSE_NOT_SUITABLE],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500', 'prohibited_unless:response,'.PropertyRequestOffer::RESPONSE_NOT_SUITABLE],
        ];
    }
}
