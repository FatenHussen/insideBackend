<?php

namespace Modules\Services\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** UC-44 step 2: revealing the requester's number states its purpose (BR-34). */
class ServiceRequestRevealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('staff') !== null;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'purpose' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
