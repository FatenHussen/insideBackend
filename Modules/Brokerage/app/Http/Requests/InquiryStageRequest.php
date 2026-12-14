<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;

/**
 * FR-ADM-03 AC-1 stage change. Closing without a deal requires a reason
 * (UC-39 A1). Whether the move is allowed is decided by the service.
 */
class InquiryStageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'stage' => ['required', 'string', Rule::in([
                BrokerageInquiry::STAGE_CONTACTED,
                BrokerageInquiry::STAGE_VIEWING,
                BrokerageInquiry::STAGE_NEGOTIATION,
                BrokerageInquiry::STAGE_DEAL,
                BrokerageInquiry::STAGE_CLOSED_WITHOUT_DEAL,
            ])],
            'note' => ['nullable', 'string', 'max:2000'],
            'reason' => [Rule::requiredIf($this->input('stage') === BrokerageInquiry::STAGE_CLOSED_WITHOUT_DEAL), 'nullable', 'string', 'min:3', 'max:1000'],
        ];
    }
}
