<?php

namespace Modules\Brokerage\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Reverses one recorded collection; the reason stays in the ledger. */
class CollectionReverseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
