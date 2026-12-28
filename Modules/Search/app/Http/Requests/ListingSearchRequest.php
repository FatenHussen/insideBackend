<?php

namespace Modules\Search\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Search\Application\Services\AttributeFilters;
use Modules\Search\Application\Services\ListingSearch;

/**
 * Validates the public search filters. Catalog references must exist and be
 * active, so a disabled region or type cannot be used to probe the data set,
 * and a status filter is deliberately absent: the public scope is fixed.
 */
class ListingSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $activeRegion = Rule::exists('catalog_regions', 'id')->where('is_active', true);

        return [
            'purpose_id' => ['sometimes', 'uuid', Rule::exists('catalog_property_purposes', 'id')->where('is_active', true)],
            'property_type_id' => ['sometimes', 'uuid', Rule::exists('catalog_property_types', 'id')->where('is_active', true)],
            'property_type_ids' => ['sometimes', 'array', 'max:20'],
            'property_type_ids.*' => ['uuid', 'distinct', Rule::exists('catalog_property_types', 'id')->where('is_active', true)],

            'governorate_id' => ['sometimes', 'uuid', $activeRegion],
            'region_id' => ['sometimes', 'uuid', $activeRegion],
            'neighborhood_id' => ['sometimes', 'uuid', Rule::exists('catalog_neighborhoods', 'id')->where('is_active', true)],

            'rooms_min' => ['sometimes', 'integer', 'between:0,99'],
            'rooms_max' => ['sometimes', 'integer', 'between:0,99', 'gte:rooms_min'],
            'floor_min' => ['sometimes', 'integer', 'between:-5,200'],
            'floor_max' => ['sometimes', 'integer', 'between:-5,200', 'gte:floor_min'],
            'area_min' => ['sometimes', 'integer', 'between:0,1000000'],
            'area_max' => ['sometimes', 'integer', 'between:0,1000000', 'gte:area_min'],

            'furnishing' => ['sometimes', 'array', 'max:3'],
            'furnishing.*' => ['string', 'distinct', Rule::in(Listing::FURNISHING_STATES)],

            'price_min' => ['sometimes', 'decimal:0,4', 'gte:0'],
            'price_max' => ['sometimes', 'decimal:0,4', 'gte:0'],
            'price_currency' => ['sometimes', 'string', 'regex:/^[A-Za-z]{3}$/'],

            'query' => ['sometimes', 'string', 'min:2', 'max:120'],
            // «عرض الكل» under the home screen's featured section.
            'featured_only' => ['sometimes', 'boolean'],
            // FR-SRCH-02: attributes[<code>] for the attributes marked filterable for the type.
            'attributes' => ['sometimes', 'array', 'max:'.AttributeFilters::MAX_FILTERS],
            'sort' => ['sometimes', 'string', Rule::in(ListingSearch::SORTS)],
            'per_page' => ['sometimes', 'integer', 'between:1,50'],
            'page' => ['sometimes', 'integer', 'min:1'],

            // The public scope is not client-selectable.
            'status' => ['prohibited'],
            'owner_user_id' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            // A price bound without a currency would compare across currencies.
            if (($this->filled('price_min') || $this->filled('price_max')) && ! $this->filled('price_currency')) {
                $validator->errors()->add('price_currency', 'A currency is required when filtering by price.');
            }

            if ($this->filled('price_min') && $this->filled('price_max')
                && (float) $this->input('price_max') < (float) $this->input('price_min')) {
                $validator->errors()->add('price_max', 'The maximum price must not be below the minimum price.');
            }

            $attributes = $this->input('attributes');
            if (is_array($attributes) && $attributes !== [] && ! $validator->errors()->hasAny(['attributes', 'property_type_id', 'property_type_ids', 'property_type_ids.*'])) {
                $typeIds = ListingSearch::chosenTypeIds($this->only(['property_type_id', 'property_type_ids']));
                foreach (app(AttributeFilters::class)->resolve($attributes, $typeIds)['errors'] as $key => $message) {
                    $validator->errors()->add($key, $message);
                }
            }
        });
    }
}
