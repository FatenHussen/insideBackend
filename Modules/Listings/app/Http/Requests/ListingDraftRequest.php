<?php

namespace Modules\Listings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Listings\Application\Services\ListingPublishing;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;

/**
 * Wizard details step (FR-LST-01). Every field is optional here so progress
 * can be saved as a draft at any point (AC-4); completeness is enforced at
 * submission. Ownership, status and visibility fields are never accepted.
 * `wizard_step` records the step the publisher reached; it is kept beside the
 * content, not in it.
 */
class ListingDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'property_type_id' => ['sometimes', 'uuid', Rule::exists('catalog_property_types', 'id')->where('is_active', true)],
            'purpose_id' => ['sometimes', 'uuid', Rule::exists('catalog_property_purposes', 'id')->where('is_active', true)],
            'region_id' => ['sometimes', 'uuid', Rule::exists('catalog_regions', 'id')->where('is_active', true)],
            'neighborhood_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('catalog_neighborhoods', 'id')->where('is_active', true)],
            'title_ar' => ['sometimes', 'string', 'min:3', 'max:200'],
            'title_en' => ['sometimes', 'nullable', 'string', 'min:3', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:500'],
            'price_amount' => ['sometimes', 'decimal:0,4', 'gt:0', 'max:9999999999999999'],
            'price_currency' => ['sometimes', 'string', Rule::in([...ListingPublishing::CURRENCIES, 'syp', 'usd'])],
            'rooms' => ['sometimes', 'nullable', 'integer', 'between:0,99'],
            'floor' => ['sometimes', 'nullable', 'integer', 'between:-5,200'],
            'furnishing' => ['sometimes', 'nullable', Rule::in(Listing::FURNISHING_STATES)],
            'area_sqm' => ['sometimes', 'nullable', 'integer', 'between:1,1000000'],
            'bathrooms' => ['sometimes', 'nullable', 'integer', 'between:0,50'],
            'attributes' => ['sometimes', 'array', 'max:100'],
            'attributes.*' => ['nullable'],
            'wizard_step' => ['sometimes', 'integer', 'between:1,'.ListingRevision::WIZARD_STEPS],
            'status' => ['prohibited'], 'owner_user_id' => ['prohibited'], 'organization_id' => ['prohibited'],
            'publisher_type' => ['prohibited'], 'featured_until' => ['prohibited'], 'hidden_at' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $attributes = $this->input('attributes');
            if (! is_array($attributes)) {
                return;
            }
            foreach (array_keys($attributes) as $key) {
                if (! is_string($key) || ! Str::isUuid($key)) {
                    $validator->errors()->add('attributes', 'Attribute keys must be attribute definition ids.');

                    return;
                }
            }
        });
    }
}
