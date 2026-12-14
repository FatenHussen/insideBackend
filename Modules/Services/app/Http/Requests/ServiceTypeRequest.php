<?php

namespace Modules\Services\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Services\Infrastructure\Persistence\Models\ServiceType;

/**
 * Managed service catalog entry. A price is optional and, when given, needs
 * both amount and currency (FR-SRV-01 AC-3); there is no payment field.
 */
class ServiceTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';
        $serviceType = $this->route('serviceType');

        return [
            'code' => [$required, 'string', 'min:2', 'max:60', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('service_types', 'code')->ignore($serviceType instanceof ServiceType ? $serviceType->id : null)],
            'name_ar' => [$required, 'string', 'min:2', 'max:160'],
            'name_en' => [$required, 'string', 'min:2', 'max:160'],
            'description_ar' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'price_amount' => ['nullable', 'decimal:0,4', 'gte:0', 'max:9999999999999999', 'required_with:price_currency'],
            'price_currency' => ['nullable', 'string', 'regex:/^[A-Z]{3}$/', 'required_with:price_amount'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'between:0,100000'],
        ];
    }
}
