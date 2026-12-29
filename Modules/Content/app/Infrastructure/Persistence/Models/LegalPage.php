<?php

namespace Modules\Content\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One version of the terms of use or the privacy policy (Figma 1:7444, the
 * /terms and /privacy pages). A draft is editable; a published version is
 * frozen. The body is plain text: blank lines separate paragraphs.
 *
 * @property string $id
 * @property string $type
 * @property string $version
 * @property string $title_ar
 * @property string|null $title_en
 * @property string $body_ar
 * @property string|null $body_en
 * @property CarbonImmutable|null $published_at
 * @property string $created_by
 * @property string|null $updated_by
 * @property string|null $published_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class LegalPage extends Model
{
    use HasUuids;

    public const TYPE_TERMS = 'terms';

    public const TYPE_PRIVACY = 'privacy';

    public const TYPES = [self::TYPE_TERMS, self::TYPE_PRIVACY];

    protected $table = 'content_legal_pages';

    protected $guarded = ['id'];

    /** The version shown in the app and on the web page, or null before the first publication. */
    public static function current(string $type): ?self
    {
        return self::query()->where('type', $type)->whereNotNull('published_at')
            ->orderByDesc('published_at')->orderByDesc('created_at')->first();
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereNotNull('published_at');
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'published_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        return $this->only(['type', 'version', 'title_ar', 'title_en', 'published_at']);
    }
}
