<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** FR-ADM-02 AC-4: an internal note, never shown to the seeker. */
class AddRequestNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return ['body' => ['required', 'string', 'max:2000']];
    }
}
