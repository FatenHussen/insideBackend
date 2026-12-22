<?php

namespace Modules\Brokerage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageCommission;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageCommissionAdjustment;
use Modules\Brokerage\Infrastructure\Persistence\Models\BrokerageCommissionCollection;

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
            // Ledger (business decision 2026-12-22): instalments, reversals and corrections.
            'collected_amount' => $commission->collected_amount,
            'remaining_amount' => $commission->remainingAmount(),
            'collections' => $commission->collections()->get()->map(fn (BrokerageCommissionCollection $collection): array => [
                'id' => $collection->id,
                'amount' => $collection->amount,
                'collected_on' => $collection->collected_on->toDateString(),
                'method_note' => $collection->method_note,
                'recorded_by' => $collection->recorded_by,
                'recorded_at' => $collection->recorded_at->toISOString(),
                'reversed_at' => $collection->reversed_at?->toISOString(),
                'reversed_by' => $collection->reversed_by,
                'reversal_reason' => $collection->reversal_reason,
            ])->values()->all(),
            'adjustments' => $commission->adjustments()->get()->map(fn (BrokerageCommissionAdjustment $adjustment): array => [
                'id' => $adjustment->id,
                'old_amount' => $adjustment->old_amount,
                'new_amount' => $adjustment->new_amount,
                'reason' => $adjustment->reason,
                'adjusted_by' => $adjustment->adjusted_by,
                'adjusted_at' => $adjustment->adjusted_at->toISOString(),
            ])->values()->all(),
        ];
    }
}
