<?php

namespace Modules\Subscriptions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FR-ADM-07 AC-1: manual activation must state the package, the duration and
 * the reason, so all three are required and the reason is not free of content.
 */
class ManualActivationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'organization_id' => ['required', 'uuid'],
            'package_version_id' => ['required', 'uuid'],
            'duration_days' => ['required', 'integer', 'between:1,3650'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'status' => ['prohibited'],
            'listing_limit' => ['prohibited'],
            'featured_credit' => ['prohibited'],
            'package_snapshot' => ['prohibited'],
        ];
    }
}
