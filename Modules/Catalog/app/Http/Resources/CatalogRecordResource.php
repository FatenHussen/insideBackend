<?php

namespace Modules\Catalog\Http\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeOption;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;

/**
 * A catalog record in its documented, closed shape (DASHBOARD_API §12).
 *
 * Values keep the model's own serialization (casts, ISO dates), so the output
 * matches what clients already read; only the field set is now fixed, and a
 * column added to a table no longer reaches clients until it is listed here.
 */
final class CatalogRecordResource extends JsonResource
{
    /** @var array<class-string<Model>, list<string>> */
    private const FIELDS = [
        Region::class => ['id', 'parent_id', 'code', 'name_ar', 'name_en', 'kind', 'display_order', 'is_active', 'created_at', 'updated_at'],
        Neighborhood::class => ['id', 'region_id', 'code', 'name_ar', 'name_en', 'display_order', 'is_active', 'created_at', 'updated_at'],
        PropertyType::class => ['id', 'code', 'name_ar', 'name_en', 'description', 'icon_key', 'display_order', 'is_active', 'created_at', 'updated_at'],
        PropertyPurpose::class => ['id', 'code', 'name_ar', 'name_en', 'display_order', 'is_active', 'created_at', 'updated_at'],
        AttributeDefinition::class => [
            'id', 'code', 'label_ar', 'label_en', 'value_type', 'display_group', 'icon_key', 'unit',
            'numeric_min', 'numeric_max', 'text_min_length', 'text_max_length', 'is_active', 'created_at', 'updated_at',
        ],
        AttributeOption::class => ['id', 'attribute_definition_id', 'code', 'label_ar', 'label_en', 'display_order', 'is_active', 'created_at', 'updated_at'],
    ];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Model $record */
        $record = $this->resource;
        $fields = self::FIELDS[$record::class] ?? [];

        $values = $record->attributesToArray();

        // Listed order, whatever the column order of the underlying table.
        return array_combine($fields, array_map(fn (string $field): mixed => $values[$field] ?? null, $fields));
    }
}
