<?php

namespace Modules\Subscriptions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionSpecialDiscount;

/**
 * FR-ADM-06 AC-1: a percentage or a fixed amount, with a validity date and a
 * use count. Exactly one of the two value shapes must be supplied; applying
 * the discount to a charge is D2 work (GAP-011).
 */
class SpecialDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'organization_id' => ['required', 'uuid'],
            'package_version_id' => ['required', 'uuid', Rule::exists('subscription_package_versions', 'id')],
            'discount_type' => ['required', 'string', 'in:percentage,fixed_amount'],
            'percentage' => ['required_if:discount_type,percentage', 'prohibited_unless:discount_type,percentage', 'decimal:0,2', 'gt:0', 'max:100'],
            'amount' => ['required_if:discount_type,fixed_amount', 'prohibited_unless:discount_type,fixed_amount', 'decimal:0,4', 'gt:0'],
            'amount_currency' => ['required_if:discount_type,fixed_amount', 'prohibited_unless:discount_type,fixed_amount', 'string', 'regex:/^[A-Z]{3}$/'],
            'max_uses' => ['sometimes', 'integer', 'between:1,1000'],
            'valid_from' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after:valid_from'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'used_count' => ['prohibited'],
            'revoked_at' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = $this->input('discount_type');
            if ($type === SubscriptionSpecialDiscount::TYPE_PERCENTAGE && $this->filled('amount')) {
                $validator->errors()->add('amount', 'A percentage discount cannot also carry a fixed amount.');
            }
        });
    }
}
