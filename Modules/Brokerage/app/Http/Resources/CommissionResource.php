<?php

namespace Modules\Brokerage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageCommission;

/** A commission with its due/collected state (FR-ADM-03 AC-2). */
final class CommissionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var BrokerageCommission $commission */
        $commission = $this->resource;

        return [
            'id' => $commission->id,
            'deal_id' => $commission->deal_id,
            'inquiry_id' => $commission->inquiry_id,
            'amount' => $commission->amount,
            'currency' => $commission->currency,
            'status' => $commission->status,
            'responsible_staff_id' => $commission->responsible_staff_id,
            'recorded_by' => $commission->recorded_by,
            'recorded_at' => $commission->recorded_at->toISOString(),
            'collected_at' => $commission->collected_at?->toDateString(),
            'collected_by' => $commission->collected_by,
            'collection_method_note' => $commission->collection_method_note,
            'collection_recorded_at' => $commission->collection_recorded_at?->toISOString(),
        ];
    }
}
