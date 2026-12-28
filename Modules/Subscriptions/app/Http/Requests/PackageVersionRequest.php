<?php

namespace Modules\Subscriptions\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * FR-ADM-05 AC-1 features: featured listing credit, search priority, verified
 * badge and Inside social publication. The price is stored as an exact decimal
 * string in US dollars (BR-31: prices are set in dollars and collected in the
 * gateway's currency at the administration's rate). Taglines are the short
 * line shown under the package name on the package selection screen.
 */
class PackageVersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name_ar' => [$required, 'string', 'min:2', 'max:255'],
            'name_en' => [$required, 'string', 'min:2', 'max:255'],
            'description_ar' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'description_en' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'tagline_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'tagline_en' => ['sometimes', 'nullable', 'string', 'max:120'],
            'price_amount' => [$required, 'decimal:0,4', 'gte:0'],
            'price_currency' => [$required, 'string', 'in:USD'],
            'duration_days' => [$required, 'integer', 'between:1,3650'],
            'listing_limit' => [$required, 'integer', 'between:0,100000'],
            'featured_credit' => ['sometimes', 'integer', 'between:0,100000'],
            'social_publication_quota' => ['sometimes', 'integer', 'between:0,100000'],
            'includes_verified_badge' => ['sometimes', 'boolean'],
            'includes_search_priority' => ['sometimes', 'boolean'],
            'trial_available' => ['sometimes', 'boolean'],
            'package_id' => ['prohibited'],
            'version_number' => ['prohibited'],
            'status' => ['prohibited'],
            'published_at' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }
}
