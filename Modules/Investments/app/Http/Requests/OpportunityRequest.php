<?php

namespace Modules\Investments\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Investments\Infrastructure\Persistence\Models\Opportunity;

/**
 * FR-INV-04 / UC-33 opportunity content: kind, the underlying project or
 * property, full cost, minimum participation, collection close and investment
 * start, expected return, funds return date and completion. The sector, the
 * upper end of the expected return range, the return period, whether the
 * return is an estimate and the precision of the start date are optional. Date ordering and the money figures are checked on the
 * merged record by the service.
 */
class OpportunityRequest extends FormRequest
{
    use ProhibitsPaymentFields;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $presence = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'kind' => [$presence, Rule::in(Opportunity::KINDS)],
            'sector' => ['sometimes', 'nullable', Rule::in(Opportunity::SECTORS)],
            'title' => [$presence, 'string', 'min:3', 'max:200'],
            'underlying_description' => [$presence, 'string', 'min:10', 'max:5000'],
            'region_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('catalog_regions', 'id')->where('is_active', true)],
            'currency' => [$presence, 'string', Rule::in([...ProjectRequest::CURRENCIES, 'syp', 'usd'])],
            'total_cost_amount' => [$presence, 'decimal:0,4', 'gt:0', 'max:9999999999999999'],
            'minimum_participation_amount' => [$presence, 'decimal:0,4', 'gt:0', 'max:9999999999999999'],
            'collection_closes_on' => [$presence, 'date_format:Y-m-d'],
            'investment_starts_on' => [$presence, 'date_format:Y-m-d'],
            'investment_starts_precision' => ['sometimes', Rule::in(Opportunity::START_PRECISIONS)],
            'expected_return_percentage' => [$presence, 'decimal:0,2', 'min:0', 'max:1000'],
            'expected_return_max_percentage' => ['sometimes', 'nullable', 'decimal:0,2', 'min:0', 'max:1000'],
            'expected_return_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'return_period' => ['sometimes', 'nullable', Rule::in(Opportunity::RETURN_PERIODS)],
            'return_is_estimated' => ['sometimes', 'boolean'],
            'funds_return_on' => [$presence, 'date_format:Y-m-d'],
            'completion_percentage' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'status' => ['prohibited'],
            'publisher_type' => ['prohibited'],
            'company_organization_id' => ['prohibited'],
            'published_at' => ['prohibited'],
            'disclaimer' => ['prohibited'],
            'disclaimer_version_id' => ['prohibited'],
            'interests' => ['prohibited'],
            'reference' => ['prohibited'],
            'closed_at' => ['prohibited'],
            'payment_method' => ['prohibited'],
            ...$this->paymentFieldRules(),
        ];
    }
}
