<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CustomerVerifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'challenge_id' => ['required', 'uuid'], 'device_id' => ['required', 'uuid'], 'code' => ['required', 'string', 'regex:/^[0-9]{6}$/'],
            'display_name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'accepted_privacy_version' => ['sometimes', 'string', 'max:80'],
            'accepted_terms_version' => ['sometimes', 'string', 'max:80'],
            'confirmation' => ['sometimes', 'accepted'],
        ];
    }
}
