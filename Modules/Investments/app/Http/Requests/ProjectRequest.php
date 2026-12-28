<?php

namespace Modules\Investments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Investments\Infrastructure\Persistence\Models\Project;
use Modules\Investments\Infrastructure\Persistence\Models\ProjectUnit;

/**
 * FR-INV-02 / UC-31 project content. Creating needs the core fields; an update
 * changes only what it sends, and `units`, when sent, replaces the unit list.
 * The construction stage, delivery precision and each unit's code, catalog
 * property type, rooms and availability are optional. Status, publisher, derived price range and
 * disclaimer are never accepted: the system derives or attaches them (AC-2,
 * FR-INV-06).
 */
class ProjectRequest extends FormRequest
{
    use ProhibitsPaymentFields;

    public const CURRENCIES = ['SYP', 'USD'];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $presence = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'string', 'min:3', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'region_id' => [$presence, 'uuid', Rule::exists('catalog_regions', 'id')->where('is_active', true)],
            'neighborhood_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('catalog_neighborhoods', 'id')->where('is_active', true)],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:300'],
            'current_status_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'construction_status' => ['sometimes', 'nullable', Rule::in(Project::CONSTRUCTION_STATUSES)],
            'completion_percentage' => [$presence, 'integer', 'min:0', 'max:100'],
            'delivery_date' => [$presence, 'date_format:Y-m-d'],
            'delivery_precision' => ['sometimes', Rule::in(Project::DELIVERY_PRECISIONS)],
            'payment_method' => [$presence, Rule::in(Project::PAYMENT_METHODS)],
            'units' => ['sometimes', 'array', 'max:200'],
            'units.*.unit_code' => ['sometimes', 'nullable', 'string', 'max:40', 'distinct:ignore_case'],
            'units.*.property_type_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('catalog_property_types', 'id')->where('is_active', true)],
            'units.*.details' => ['required', 'string', 'min:2', 'max:500'],
            'units.*.rooms' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:99'],
            'units.*.area_sqm' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'units.*.price_amount' => ['required', 'decimal:0,4', 'gt:0', 'max:9999999999999999'],
            'units.*.price_currency' => ['required', 'string', Rule::in([...self::CURRENCIES, 'syp', 'usd'])],
            'units.*.availability' => ['sometimes', Rule::in(ProjectUnit::AVAILABILITIES)],
            'status' => ['prohibited'],
            'publisher_type' => ['prohibited'],
            'developer_organization_id' => ['prohibited'],
            'min_price' => ['prohibited'],
            'max_price' => ['prohibited'],
            'price_ranges' => ['prohibited'],
            'published_at' => ['prohibited'],
            'disclaimer' => ['prohibited'],
            'disclaimer_version_id' => ['prohibited'],
            'reference' => ['prohibited'],
            ...$this->paymentFieldRules(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $neighborhoodId = $this->input('neighborhood_id');
            $regionId = $this->input('region_id');
            if (! is_string($neighborhoodId) || $validator->errors()->isNotEmpty()) {
                return;
            }
            if (! is_string($regionId)) {
                $validator->errors()->add('region_id', 'Send the region together with the neighborhood.');

                return;
            }
            if (! Neighborhood::query()->whereKey($neighborhoodId)->where('region_id', $regionId)->exists()) {
                $validator->errors()->add('neighborhood_id', 'The neighborhood does not belong to the selected region.');
            }
        });
    }
}
