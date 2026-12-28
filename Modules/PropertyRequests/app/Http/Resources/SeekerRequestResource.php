<?php

namespace Modules\PropertyRequests\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\PropertyRequests\Application\Services\CatalogLabels;
use Modules\PropertyRequests\Application\Services\RequestSummary;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * A request as its seeker sees it in "My requests" (FR-REQ-03). Internal
 * fields (assignee, staff ids, no-response mark) are never included.
 *
 * Counters are present when the query loaded them with `withCount`. `labels`
 * names the criteria ids for display; `stage` is the app's progress step;
 * `title` is the card heading «شقة للشراء في المزة», the same text the
 * notifications carry as `summary_ar`/`summary_en`.
 *
 * @mixin PropertyRequest
 */
class SeekerRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var PropertyRequest $model */
        $model = $this->resource;

        return [
            'id' => $model->id,
            'reference' => $model->reference,
            'status' => $model->status,
            'stage' => $model->stage(),
            'title' => app(RequestSummary::class)->for($model),
            'criteria' => self::criteria($model),
            'labels' => app(CatalogLabels::class)->for($model),
            'rejection' => $model->status === PropertyRequest::STATUS_REJECTED ? [
                'reason_code' => $model->rejection_reason_code,
                'reason_label' => PropertyRequest::rejectionLabel($model->rejection_reason_code),
                'note' => $model->rejection_note,
            ] : null,
            'closure' => $model->status === PropertyRequest::STATUS_CLOSED ? [
                'reason' => $model->closure_reason,
                'merged_into_reference' => $model->merged_into_id !== null ? $model->mergedInto?->reference : null,
            ] : null,
            'pending_continuation_question' => $model->hasPendingContinuationQuestion(),
            'offers_count' => $this->whenCounted('offers'),
            'unanswered_offers_count' => $this->when($model->getAttribute('unanswered_offers_count') !== null, fn (): int => (int) $model->getAttribute('unanswered_offers_count')),
            'new_matches_count' => $this->when($model->getAttribute('new_matches_count') !== null, fn (): int => (int) $model->getAttribute('new_matches_count')),
            'matches_count' => $this->when($model->getAttribute('matches_count') !== null, fn (): int => (int) $model->getAttribute('matches_count')),
            'last_activity_at' => $model->last_activity_at->toISOString(),
            'continuation_asked_at' => $model->continuation_asked_at?->toISOString(),
            'created_at' => $model->created_at->toISOString(),
            'updated_at' => $model->updated_at->toISOString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function criteria(PropertyRequest $model): array
    {
        return [
            'purpose_id' => $model->purpose_id,
            'property_type_id' => $model->property_type_id,
            'region_id' => $model->region_id,
            'neighborhood_id' => $model->neighborhood_id,
            'budget' => [
                'min' => $model->budget_min,
                'max' => $model->budget_max,
                'currency' => $model->budget_currency,
            ],
            'rooms' => $model->rooms,
            'area_sqm' => $model->area_sqm,
            'floor' => $model->floor,
            'finishing' => $model->finishing,
            'furnishing' => $model->furnishing,
            'legal_status' => $model->legal_status,
            'description' => $model->description,
            'rent_duration_months' => $model->rent_duration_months,
        ];
    }
}
