<?php

namespace Modules\Content\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Content\Infrastructure\Persistence\Models\Faq;

/**
 * A frequently asked question. The public view omits the dashboard fields.
 *
 * @mixin Faq
 */
final class FaqResource extends JsonResource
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
        $faq = [
            'id' => $this->id,
            'question_ar' => $this->question_ar,
            'question_en' => $this->question_en,
            'answer_ar' => $this->answer_ar,
            'answer_en' => $this->answer_en,
            'display_order' => $this->display_order,
        ];
        if ($this->staffView) {
            $faq['is_active'] = $this->is_active;
            $faq['created_at'] = $this->created_at?->toISOString();
            $faq['updated_at'] = $this->updated_at?->toISOString();
        }

        return $faq;
    }
}
