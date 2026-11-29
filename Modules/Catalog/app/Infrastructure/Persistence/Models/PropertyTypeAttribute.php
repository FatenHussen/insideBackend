<?php

namespace Modules\Catalog\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

final class PropertyTypeAttribute extends Pivot
{
    public $incrementing = false;

    protected $table = 'catalog_property_type_attributes';

    protected $keyType = 'string';

    protected function casts(): array
    {
        return ['is_required' => 'boolean', 'is_filterable' => 'boolean', 'display_order' => 'integer', 'validation_overrides' => 'array'];
    }
}
