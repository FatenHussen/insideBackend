<?php

namespace Modules\Settings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Settings\Domain\Rules\AuthenticationSettingSchema;

class UpdateAuthenticationSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return AuthenticationSettingSchema::rules();
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (array_diff(array_keys($this->all()), array_keys(AuthenticationSettingSchema::DEFAULTS)) !== []) {
                $validator->errors()->add('settings', 'Unsupported authentication setting.');
            }
        });
    }
}
