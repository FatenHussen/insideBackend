<?php

namespace Modules\Listings\Infrastructure\Persistence\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;

/**
 * A typed value for one type-specific catalog attribute. The populated column
 * follows the definition's value_type, which Catalog forbids changing once the
 * attribute is mapped, so stored values stay interpretable.
 *
 * @property string $id
 * @property string $listing_id
 * @property string $attribute_definition_id
 * @property string|null $numeric_value
 * @property string|null $text_value
 * @property bool|null $boolean_value
 * @property string|null $option_id
 */
final class ListingAttributeValue extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    /** @return BelongsTo<AttributeDefinition, $this> */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(AttributeDefinition::class, 'attribute_definition_id');
    }

    protected function casts(): array
    {
        return ['numeric_value' => 'decimal:4', 'boolean_value' => 'boolean'];
    }
}
