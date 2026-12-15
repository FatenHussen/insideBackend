<?php

namespace Modules\Catalog\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** @property string $id
 * @property string $code
 * @property string $name_ar
 * @property string $name_en
 * @property string|null $icon_key
 * @property bool $is_active
 */
final class PropertyType extends Model
{
    use HasUuids;

    protected $table = 'catalog_property_types';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'display_order' => 'integer'];
    }

    /**
     * @return BelongsToMany<AttributeDefinition, $this>
     */
    /** @return BelongsToMany<AttributeDefinition, $this, PropertyTypeAttribute, 'pivot'> */
    public function attributes(): BelongsToMany
    {
        return $this->belongsToMany(AttributeDefinition::class, 'catalog_property_type_attributes')
            ->using(PropertyTypeAttribute::class)
            ->withPivot(['id', 'is_required', 'is_filterable', 'display_order', 'validation_overrides'])
            ->withTimestamps();
    }
}
