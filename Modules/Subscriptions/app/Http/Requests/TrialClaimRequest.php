<?php

namespace Modules\Subscriptions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TrialClaimRequest extends FormRequest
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
            'organization_id' => ['prohibited'],
            'status' => ['prohibited'],
            'starts_at' => ['prohibited'],
            'ends_at' => ['prohibited'],
            'listing_limit' => ['prohibited'],
            'featured_credit' => ['prohibited'],
        ];
    }
}
