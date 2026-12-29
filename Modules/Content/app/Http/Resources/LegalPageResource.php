<?php

namespace Modules\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Content\Infrastructure\Persistence\Models\LegalPage;

/**
 * A version of the terms or the privacy policy. `updated_at` is the date the
 * app prints as «آخر تحديث» (Figma 1:7444): when the version was published.
 *
 * @mixin LegalPage
 */
final class LegalPageResource extends JsonResource
{
    private bool $staffView = false;

    public function forStaff(): self
    {
        $this->staffView = true;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $page = [
            'type' => $this->type,
            'version' => $this->version,
            'title_ar' => $this->title_ar,
            'title_en' => $this->title_en,
            'body_ar' => $this->body_ar,
            'body_en' => $this->body_en,
            'format' => 'text',
            'updated_at' => $this->published_at?->toISOString(),
            'url' => url('/'.$this->type),
        ];
        if ($this->staffView) {
            $page = ['id' => $this->id] + $page + [
                'status' => $this->isPublished() ? 'published' : 'draft',
                'published_at' => $this->published_at?->toISOString(),
                'created_at' => $this->created_at?->toISOString(),
                'edited_at' => $this->updated_at?->toISOString(),
            ];
        }

        return $page;
    }
}
