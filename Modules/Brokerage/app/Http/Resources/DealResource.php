<?php

namespace Modules\Brokerage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageDeal;

/** A recorded deal; the value is the exact decimal string as stored. */
final class DealResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var BrokerageDeal $deal */
        $deal = $this->resource;

        return [
            'id' => $deal->id,
            'inquiry_id' => $deal->inquiry_id,
            'listing_id' => $deal->listing_id,
            'deal_value' => $deal->deal_value,
            'currency' => $deal->currency,
            'deal_date' => $deal->deal_date->toDateString(),
            'terms_version_id' => $deal->terms_version_id,
            'terms_version_number' => $deal->terms_version_number,
            'responsible_staff_id' => $deal->responsible_staff_id,
            'recorded_by' => $deal->recorded_by,
            'note' => $deal->note,
            'created_at' => $deal->created_at->toISOString(),
        ];
    }
}
