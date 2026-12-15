<?php

namespace Modules\Catalog\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property bool $is_active
 */
final class PropertyPurpose extends Model
{
    use HasUuids;

    protected $table = 'catalog_property_purposes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'display_order' => 'integer'];
    }
}
