<?php

namespace Modules\Notifications\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * FR-ADM-09 campaign content and segment. Segment criteria are allowlisted:
 * account type, interest region/purpose/type and language. Free-form queries
 * or individual phone lists are not accepted. Regions, purposes and types
 * must be active, as the dashboard pickers (the public catalog) list them.
 */
class CampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $presence = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'category' => [$presence, Rule::in(['marketing', 'operational'])],
            'title_ar' => [$presence, 'string', 'min:2', 'max:200'],
            'title_en' => [$presence, 'string', 'min:2', 'max:200'],
            'body_ar' => [$presence, 'string', 'min:2', 'max:1000'],
            'body_en' => [$presence, 'string', 'min:2', 'max:1000'],
            ...self::audienceRules($presence === 'required' ? 'present' : 'sometimes'),
            'deep_link' => ['sometimes', 'nullable', 'array:screen,target_id'],
            'deep_link.screen' => ['required_with:deep_link', 'string', Rule::in(['home', 'listing', 'office', 'requests', 'services', 'notifications'])],
            'deep_link.target_id' => ['sometimes', 'nullable', 'uuid'],
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function audienceRules(string $presence = 'present'): array
    {
        return [
            'audience' => [$presence, 'array:account_types,region_ids,purpose_ids,property_type_ids,languages'],
            'audience.account_types' => ['sometimes', 'array', 'max:4'],
            'audience.account_types.*' => ['string', 'distinct', Rule::in(['individual', 'office', 'developer', 'investment_company'])],
            'audience.region_ids' => ['sometimes', 'array', 'max:50'],
            'audience.region_ids.*' => ['uuid', 'distinct', Rule::exists('catalog_regions', 'id')->where('is_active', true)],
            'audience.purpose_ids' => ['sometimes', 'array', 'max:10'],
            'audience.purpose_ids.*' => ['uuid', 'distinct', Rule::exists('catalog_property_purposes', 'id')->where('is_active', true)],
            'audience.property_type_ids' => ['sometimes', 'array', 'max:30'],
            'audience.property_type_ids.*' => ['uuid', 'distinct', Rule::exists('catalog_property_types', 'id')->where('is_active', true)],
            'audience.languages' => ['sometimes', 'array', 'max:2'],
            'audience.languages.*' => ['string', 'distinct', Rule::in(['ar', 'en'])],
        ];
    }
}
