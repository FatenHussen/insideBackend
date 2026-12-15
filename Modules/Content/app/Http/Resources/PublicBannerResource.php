<?php

namespace Modules\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Content\Infrastructure\Persistence\Models\Banner;

/**
 * A live banner as the app renders it. Both language fields are returned so
 * the client chooses; staff identities are not exposed.
 *
 * @mixin Banner
 */
final class PublicBannerResource extends JsonResource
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
            'image_url' => route('api.v1.public.banners.image', $this->id),
            'placement' => $this->placement,
            'link' => $this->link(),
            'display_order' => $this->display_order,
            'starts_at' => $this->starts_at->toISOString(),
            'ends_at' => $this->ends_at->toISOString(),
        ];
    }
}
