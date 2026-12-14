<?php

namespace Modules\Investments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FR-INV-03 / UC-32: new percentage, images and a note. A decrease must also
 * carry `confirm_decrease=true` and a reason (UC-32 ر1); the service compares
 * against the approved percentage.
 */
class ProgressUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'percentage' => ['required', 'integer', 'min:0', 'max:100'],
            'note' => ['required', 'string', 'min:3', 'max:2000'],
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'confirm_decrease' => ['sometimes', 'boolean'],
            'decrease_reason' => ['sometimes', 'nullable', 'string', 'min:3', 'max:1000'],
            'status' => ['prohibited'],
        ];
    }
}
