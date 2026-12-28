<?php

namespace Modules\Brokerage\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BrokerageTermsVersionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'version_number' => $this->resource->version_number,
            'title_ar' => $this->resource->title_ar,
            'title_en' => $this->resource->title_en,
            'body_ar' => $this->resource->body_ar,
            'body_en' => $this->resource->body_en,
            'status' => $this->resource->status,
            'body_hash' => $this->resource->body_hash,
            'effective_on' => $this->resource->effective_on?->toDateString(),
            'published_at' => $this->resource->published_at?->toISOString(),
            'retired_at' => $this->resource->retired_at?->toISOString(),
            'consents_count' => $this->whenCounted('consents'),
        ];
    }
}
