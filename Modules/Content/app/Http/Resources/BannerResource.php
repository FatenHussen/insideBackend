<?php

namespace Modules\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Content\Infrastructure\Persistence\Models\Banner;

/**
 * Dashboard view of a banner, including inactive, scheduled and expired ones.
 *
 * @mixin Banner
 */
final class BannerResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title_ar' => $this->title_ar,
            'title_en' => $this->title_en,
            'subtitle_ar' => $this->subtitle_ar,
            'subtitle_en' => $this->subtitle_en,
            'cta_label_ar' => $this->cta_label_ar,
            'cta_label_en' => $this->cta_label_en,
            'image_url' => route('api.v1.admin.banners.image', $this->id),
            'placement' => $this->placement,
            'link' => $this->link(),
            'starts_at' => $this->starts_at->toISOString(),
            'ends_at' => $this->ends_at->toISOString(),
            'is_active' => $this->is_active,
            'status' => $this->status(),
            'display_order' => $this->display_order,
            'created_by' => $this->created_by,
            'updated_by' => $this->updated_by,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
