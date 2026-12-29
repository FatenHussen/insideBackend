<?php

namespace Modules\Content\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One «أسئلة شائعة» entry on «المساعدة والدعم» (Figma 1:7327).
 *
 * @property string $id
 * @property string $question_ar
 * @property string|null $question_en
 * @property string $answer_ar
 * @property string|null $answer_en
 * @property int $display_order
 * @property bool $is_active
 * @property string $created_by
 * @property string|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Faq extends Model
{
    use HasUuids;

    protected $table = 'content_faqs';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'is_active' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return $this->only(['question_ar', 'question_en', 'answer_ar', 'answer_en', 'display_order', 'is_active']);
    }
}
