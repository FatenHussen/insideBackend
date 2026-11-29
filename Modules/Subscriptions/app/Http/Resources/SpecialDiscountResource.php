<?php

namespace Modules\Subscriptions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SpecialDiscountResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'organization_id' => $this->resource->organization_id,
            'package_version_id' => $this->resource->package_version_id,
            'discount_type' => $this->resource->discount_type,
            'percentage' => $this->resource->percentage,
            'amount' => $this->resource->amount,
            'amount_currency' => $this->resource->amount_currency,
            'max_uses' => $this->resource->max_uses,
            'used_count' => $this->resource->used_count,
            'valid_from' => $this->resource->valid_from->toISOString(),
            'valid_until' => $this->resource->valid_until->toISOString(),
            'revoked_at' => $this->resource->revoked_at?->toISOString(),
            'is_redeemable' => $this->resource->isRedeemable(),
            'note' => $this->resource->note,
        ];
    }
}
