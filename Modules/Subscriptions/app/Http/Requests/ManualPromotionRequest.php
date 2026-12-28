<?php

namespace Modules\Subscriptions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;

/**
 * FR-ADM-07 AC-2: a manual promotion states its target (an office or a
 * listing), placement and duration; the reason is required like manual
 * activation's.
 */
class ManualPromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'target_type' => ['required', Rule::in(SubscriptionPromotion::TARGETS)],
            'target_id' => ['required', 'uuid'],
            'placement' => ['required', Rule::in(SubscriptionPromotion::PLACEMENTS)],
            'starts_at' => ['sometimes', 'date', 'after_or_equal:today'],
            'duration_days' => ['required', 'integer', 'between:1,365'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'source' => ['prohibited'],
            'ends_at' => ['prohibited'],
        ];
    }
}
