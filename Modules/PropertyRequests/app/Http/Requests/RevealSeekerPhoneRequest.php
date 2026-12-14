<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** UC-38 A1 / BR-34: every number reveal records its purpose. */
class RevealSeekerPhoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['purpose' => ['required', 'string', 'min:3', 'max:300']];
    }
}
