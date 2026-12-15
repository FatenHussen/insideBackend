<?php

namespace Modules\Subscriptions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The package an office wants to move to, for a quote or a scheduled
 * downgrade. Prices, dates and limits always come from the server.
 */
class PackageChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'package_version_id' => ['required', 'uuid'],
            'amount' => ['prohibited'],
            'effective_at' => ['prohibited'],
        ];
    }
}
