<?php

namespace Modules\Catalog\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A governorate ("محافظة") or a region within one ("منطقة"), distinguished by
 * `kind`. A region's parent is the governorate containing it.
 *
 * @property string $id
 * @property string|null $parent_id
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property string $kind
 * @property int $display_order
 * @property bool $is_active
 */
final class Region extends Model
{
    use HasUuids;

    protected $table = 'catalog_regions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'display_order' => 'integer'];
    }
}
