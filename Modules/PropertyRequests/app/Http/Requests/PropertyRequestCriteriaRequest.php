<?php

namespace Modules\PropertyRequests\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * FR-REQ-01 criteria shared by submission and edit. Mandatory: purpose, type,
 * region or neighborhood, and the maximum budget with its currency (AC-3).
 * The request form asks only for a ceiling, so an omitted or empty minimum
 * budget means no lower bound (0). Rent duration is accepted only with the
 * purpose "rent" (AC-2). Server-owned fields can never be supplied by the
 * client.
 */
abstract class PropertyRequestCriteriaRequest extends FormRequest
{
    /** Exact decimal with at most 16 integer and 4 fractional digits (decimal(20,4)). */
    private const AMOUNT_PATTERN = '/^\d{1,16}(\.\d{1,4})?$/';

    private const NO_MINIMUM_BUDGET = '0';

    public function authorize(): bool
    {
        return true;
    }

    /** The request being edited, or null on submission. */
    abstract protected function current(): ?PropertyRequest;

    /**
     * A submission without a minimum budget, or an edit that clears it,
     * stores 0; an edit that leaves it out keeps the stored value.
     */
    protected function prepareForValidation(): void
    {
        $minimum = $this->input('budget_min');
        $cleared = $this->has('budget_min') && ($minimum === null || $minimum === '');
        $omittedOnSubmission = ! $this->has('budget_min') && $this->isMethod('POST');

        if ($cleared || $omittedOnSubmission) {
            $this->merge(['budget_min' => self::NO_MINIMUM_BUDGET]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    protected function criteriaRules(bool $partial): array
    {
        $presence = $partial ? 'sometimes' : 'required';

        return [
            'purpose_id' => [$presence, 'uuid', Rule::exists('catalog_property_purposes', 'id')->where('is_active', true)],
            'property_type_id' => [$presence, 'uuid', Rule::exists('catalog_property_types', 'id')->where('is_active', true)],
            'region_id' => [$partial ? 'sometimes' : 'required_without:neighborhood_id', 'nullable', 'uuid', Rule::exists('catalog_regions', 'id')->where('is_active', true)],
            'neighborhood_id' => [$partial ? 'sometimes' : 'required_without:region_id', 'nullable', 'uuid', Rule::exists('catalog_neighborhoods', 'id')->where('is_active', true)],
            'budget_min' => ['sometimes', 'numeric', 'regex:'.self::AMOUNT_PATTERN],
            'budget_max' => [$presence, 'numeric', 'regex:'.self::AMOUNT_PATTERN, 'gt:0'],
            'budget_currency' => [$presence, 'string', Rule::in(PropertyRequest::CURRENCIES)],
            'rooms' => ['sometimes', 'nullable', 'integer', 'between:0,50'],
            'area_sqm' => ['sometimes', 'nullable', 'integer', 'between:1,1000000'],
            'floor' => ['sometimes', 'nullable', 'integer', 'between:-5,200'],
            'finishing' => ['sometimes', 'nullable', 'string', Rule::in(PropertyRequest::FINISHING_STATES)],
            'furnishing' => ['sometimes', 'nullable', 'string', Rule::in(PropertyRequest::FURNISHING_STATES)],
            'legal_status' => ['sometimes', 'nullable', 'string', 'max:150'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'rent_duration_months' => ['sometimes', 'nullable', 'integer', 'between:1,120'],
            'reference' => ['prohibited'],
            'status' => ['prohibited'],
            'seeker_user_id' => ['prohibited'],
            'assigned_staff_id' => ['prohibited'],
            'merged_into_id' => ['prohibited'],
        ];
    }

    /** Cross-field rules evaluated on the effective values (input over current). */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $current = $this->current();
            $value = fn (string $field): mixed => $this->has($field) ? $this->input($field) : $current?->getAttribute($field);

            $min = $value('budget_min');
            $max = $value('budget_max');
            if (is_numeric($min) && is_numeric($max) && bccomp((string) $min, (string) $max, 4) > 0) {
                $validator->errors()->add('budget_max', 'The maximum budget must be greater than or equal to the minimum budget.');
            }

            $regionId = $value('region_id');
            $neighborhoodId = $value('neighborhood_id');
            if ($regionId === null && $neighborhoodId === null) {
                $validator->errors()->add('region_id', 'Choose a region or a neighborhood.');
            }
            if (is_string($regionId) && is_string($neighborhoodId) && ($this->has('region_id') || $this->has('neighborhood_id'))) {
                $neighborhoodRegion = Neighborhood::query()->whereKey($neighborhoodId)->value('region_id');
                $parent = is_string($neighborhoodRegion) ? Region::query()->whereKey($neighborhoodRegion)->value('parent_id') : null;
                if ($neighborhoodRegion !== $regionId && $parent !== $regionId) {
                    $validator->errors()->add('neighborhood_id', 'The neighborhood is not inside the chosen region.');
                }
            }

            if ($this->filled('rent_duration_months')) {
                $purposeId = $value('purpose_id');
                $purposeCode = is_string($purposeId) ? PropertyPurpose::query()->whereKey($purposeId)->value('code') : null;
                if ($purposeCode !== 'rent') {
                    $validator->errors()->add('rent_duration_months', 'A rent duration is allowed only when the purpose is rent.');
                }
            }
        });
    }
}
