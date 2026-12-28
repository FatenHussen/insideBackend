<?php

namespace Modules\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;

/**
 * Dashboard view of a splash or welcome screen.
 *
 * @mixin AppScreen
 */
final class AppScreenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'image_url' => $this->image_path ? route('api.v1.admin.app-screens.image', $this->key) : null,
            'tagline_ar' => $this->tagline_ar,
            'tagline_en' => $this->tagline_en,
            'location_ar' => $this->location_ar,
            'location_en' => $this->location_en,
            'headline_ar' => $this->headline_ar,
            'headline_en' => $this->headline_en,
            'body_ar' => $this->body_ar,
            'body_en' => $this->body_en,
            'primary_cta_ar' => $this->primary_cta_ar,
            'primary_cta_en' => $this->primary_cta_en,
            'secondary_cta_ar' => $this->secondary_cta_ar,
            'secondary_cta_en' => $this->secondary_cta_en,
            'tertiary_cta_ar' => $this->tertiary_cta_ar,
            'tertiary_cta_en' => $this->tertiary_cta_en,
            'updated_by' => $this->updated_by,
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
