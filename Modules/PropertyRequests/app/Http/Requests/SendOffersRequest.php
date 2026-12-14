<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** FR-ADM-02 AC-3: one or several properties at once, with an optional note. */
class SendOffersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'listing_ids' => ['required', 'array', 'min:1', 'max:20'],
            'listing_ids.*' => ['required', 'uuid', 'distinct'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
