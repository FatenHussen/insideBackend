<?php

namespace Modules\Services\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Services\Infrastructure\Persistence\Models\ServiceType;

/**
 * A service catalog entry. `price` is null unless the dashboard set one
 * (FR-SRV-01 AC-3); it is informational only and never payable in the app.
 *
 * @mixin ServiceType
 */
final class ServiceTypeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'description_ar' => $this->description_ar,
            'description_en' => $this->description_en,
            'price' => $this->displayedPrice(),
            'is_active' => $this->is_active,
            'display_order' => $this->display_order,
        ];
    }
}
