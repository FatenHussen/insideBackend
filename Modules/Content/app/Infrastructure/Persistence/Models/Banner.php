<?php

namespace Modules\Content\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A promotional banner shown in one app placement during its display period
 * (FR-ADM-15 AC-1). Parity with the legacy banner feature is unverified
 * (GAP-013).
 *
 * @property string $id
 * @property string $title_ar
 * @property string|null $title_en
 * @property string|null $subtitle_ar
 * @property string|null $subtitle_en
 * @property string|null $cta_label_ar
 * @property string|null $cta_label_en
 * @property string $image_path
 * @property string $placement
 * @property string $link_type
 * @property string|null $link_screen
 * @property string|null $link_target_id
 * @property string|null $link_url
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property bool $is_active
 * @property int $display_order
 * @property string $created_by
 * @property string|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
final class Banner extends Model
{
    use HasUuids;

    public const DISK = 'public';

    public const DIRECTORY = 'content/banners';

    /** @var list<string> */
    public const PLACEMENTS = ['home_top', 'home_middle', 'search_top'];

    public const LINK_NONE = 'none';

    public const LINK_INTERNAL = 'internal';

    public const LINK_EXTERNAL = 'external';

    /** @var list<string> */
    public const LINK_TYPES = [self::LINK_NONE, self::LINK_INTERNAL, self::LINK_EXTERNAL];

    /**
     * In-app screens a banner may open. Only `listing` and `organization`
     * take a target id; the others are top-level screens.
     *
     * @var list<string>
     */
    public const SCREENS = ['home', 'search', 'listing', 'organization', 'services', 'packages', 'property_request'];

    /** @var list<string> */
    public const SCREENS_WITH_TARGET = ['listing', 'organization'];

    /** @var list<string> */
    public const STATUSES = ['inactive', 'scheduled', 'live', 'expired'];

    /** @var list<string> */
    public const AUDITED_FIELDS = [
        'title_ar', 'title_en', 'subtitle_ar', 'subtitle_en', 'cta_label_ar', 'cta_label_en', 'image_path', 'placement', 'link_type', 'link_screen',
        'link_target_id', 'link_url', 'starts_at', 'ends_at', 'is_active', 'display_order',
    ];

    protected $table = 'content_banners';

    protected $guarded = ['*'];

    public function status(?CarbonImmutable $at = null): string
    {
        $at ??= CarbonImmutable::now();

        return match (true) {
            ! $this->is_active => 'inactive',
            $at->lt($this->starts_at) => 'scheduled',
            $at->gte($this->ends_at) => 'expired',
            default => 'live',
        };
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInStatus(Builder $query, string $status, ?CarbonImmutable $at = null): Builder
    {
        $at ??= CarbonImmutable::now();

        return match ($status) {
            'inactive' => $query->where('is_active', false),
            'scheduled' => $query->where('is_active', true)->where('starts_at', '>', $at),
            'expired' => $query->where('is_active', true)->where('ends_at', '<=', $at),
            default => $query->where('is_active', true)->where('starts_at', '<=', $at)->where('ends_at', '>', $at),
        };
    }

    /** @return array{type: string, screen: string|null, target_id: string|null, url: string|null} */
    public function link(): array
    {
        return [
            'type' => $this->link_type,
            'screen' => $this->link_screen,
            'target_id' => $this->link_target_id,
            'url' => $this->link_url,
        ];
    }

    /** @return array<string, mixed> */
    public function auditSnapshot(): array
    {
        $snapshot = $this->only(self::AUDITED_FIELDS);
        $snapshot['starts_at'] = $this->starts_at->toISOString();
        $snapshot['ends_at'] = $this->ends_at->toISOString();

        return $snapshot;
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'is_active' => 'boolean',
            'display_order' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
