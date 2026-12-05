<?php

namespace Modules\Listings\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One image of a listing revision. FR-LST-02 requires between 3 and 20 of
 * them; the explicit display order makes the first image a deliberate cover.
 *
 * `path` on `disk` is the original kept for the team; `display_path` on
 * `display_disk` is the publicly served variant, watermarked for owner
 * listings (FR-LST-02 AC-1).
 *
 * @property string $id
 * @property string $listing_id
 * @property string|null $revision_id
 * @property string $path
 * @property string $disk
 * @property string|null $display_path
 * @property string|null $display_disk
 * @property int $display_order
 * @property int $byte_size
 * @property string $mime_type
 * @property string $content_hash
 */
final class ListingImage extends Model
{
    use HasUuids;

    /** @var int FR-LST-02 lower bound. */
    public const MINIMUM_PER_LISTING = 3;

    /** @var int FR-LST-02 upper bound. */
    public const MAXIMUM_PER_LISTING = 20;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['display_order' => 'integer', 'byte_size' => 'integer'];
    }

    /** @return array{disk: string, path: string} */
    public function publicFile(): array
    {
        return $this->display_path !== null
            ? ['disk' => (string) ($this->display_disk ?? $this->disk), 'path' => $this->display_path]
            : ['disk' => $this->disk, 'path' => $this->path];
    }
}
