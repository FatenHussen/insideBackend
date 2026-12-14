<?php

namespace Modules\Investments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FR-INV-05 / UC-34 steps 4-5: an optional expected amount (exact decimal, in
 * the opportunity's currency) and the acknowledgement of the disclaimer
 * version the seeker read. No payment data of any kind is accepted (AC-3).
 */
class InterestRequest extends FormRequest
{
    use ProhibitsPaymentFields;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'expected_amount' => ['sometimes', 'nullable', 'decimal:0,4', 'gt:0', 'max:9999999999999999'],
            'disclaimer_acknowledged' => ['required', 'accepted'],
            'disclaimer_version_id' => ['required', 'uuid'],
            'payment_method' => ['prohibited'],
            'currency' => ['prohibited'],
            ...$this->paymentFieldRules(),
        ];
    }
}
