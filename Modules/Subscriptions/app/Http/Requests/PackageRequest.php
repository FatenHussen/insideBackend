<?php

namespace Modules\Subscriptions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PackageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'code' => $creating ? ['required', 'string', 'min:2', 'max:64', 'regex:/^[a-z0-9_]+$/'] : ['prohibited'],
            'name_ar' => [$creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:255'],
            'name_en' => [$creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'between:0,65535'],
            'created_by' => ['prohibited'],
        ];
    }
}
