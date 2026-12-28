<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageInquiry;

/**
 * FR-SRCH-06: the seeker names the listing and the channel. The seeker is the
 * authenticated user and is never taken from the payload.
 */
class InquiryContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->filled('channel')) {
            $this->merge(['channel' => 'whatsapp']);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'listing_id' => ['required', 'uuid'],
            'channel' => ['sometimes', 'string', Rule::in(BrokerageInquiry::CHANNELS)],
            'seeker_user_id' => ['prohibited'],
            'stage' => ['prohibited'],
            'assigned_staff_id' => ['prohibited'],
        ];
    }
}
