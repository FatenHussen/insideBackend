<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** BR-34: every reveal states its purpose, which is stored with the access record. */
class SensitiveRevealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'purpose' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
