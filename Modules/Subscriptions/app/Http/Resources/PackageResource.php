<?php

namespace Modules\Subscriptions\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PackageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'code' => $this->resource->code,
            'name_ar' => $this->resource->name_ar,
            'name_en' => $this->resource->name_en,
            'is_active' => $this->resource->is_active,
            'display_order' => $this->resource->display_order,
            'versions' => PackageVersionResource::collection($this->whenLoaded('versions')),
        ];
    }
}
