<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CustomerDeletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'confirmation' => ['required', 'accepted'], 'device_id' => ['required', 'uuid'],
            'challenge_id' => ['sometimes', 'required_with:code', 'uuid'],
            'code' => ['sometimes', 'required_with:challenge_id', 'string', 'regex:/^[0-9]{6}$/'],
        ];
    }
}
