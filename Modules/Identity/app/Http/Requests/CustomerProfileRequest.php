<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Identity\Domain\Contracts\AuthenticationSettings;

class CustomerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'display_name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'email' => ['sometimes', 'nullable', 'email:rfc,filter', 'max:255'],
            'preferred_language' => ['sometimes', Rule::in(app(AuthenticationSettings::class)->all()['supported_languages'])],
            'marketing_opt_in' => ['sometimes', 'boolean'],
            'requested_account_types' => ['sometimes', 'array', 'min:1', 'max:4'],
            'requested_account_types.*' => ['string', 'distinct', Rule::in(['individual', 'office', 'developer', 'investment_company'])],
            'profile_image' => ['sometimes', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'home_region_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('catalog_regions', 'id')->where('is_active', true)],
            'phone' => ['prohibited'], 'status' => ['prohibited'], 'id' => ['prohibited'],
            'roles' => ['prohibited'], 'permissions' => ['prohibited'], 'organization_verified' => ['prohibited'],
        ];
    }
}
