<?php

namespace Modules\Catalog\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $attribute_definition_id
 * @property string $code
 * @property string $label_ar
 * @property string $label_en
 */
final class AttributeOption extends Model
{
    use HasUuids;

    protected $table = 'catalog_attribute_options';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'display_order' => 'integer'];
    }
}
