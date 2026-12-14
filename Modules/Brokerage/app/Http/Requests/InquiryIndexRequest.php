<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;

/** Staff queue filters. Record scope is applied by InquiryAccess, never by a filter. */
class InquiryIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'stage' => ['sometimes', 'string', Rule::in([...BrokerageInquiry::STAGE_SEQUENCE, BrokerageInquiry::STAGE_CLOSED_WITHOUT_DEAL])],
            'assignment' => ['sometimes', 'string', Rule::in(['mine', 'unassigned'])],
            'listing_id' => ['sometimes', 'uuid'],
            'open' => ['sometimes', 'boolean'],
        ];
    }
}
