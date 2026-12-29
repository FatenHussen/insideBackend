<?php

namespace Modules\Catalog\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use App\Shared\Http\PageSize;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Http\Resources\CatalogRecordResource;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeOption;
use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;

final class CatalogController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    /**
     * Active catalog rows for the public pickers. The area picker narrows
     * regions by governorate (`parent_id`), level (`kind`) and a name search
     * (`q`); neighborhoods narrow by region and name. Absent or empty filters
     * leave the list as it was.
     */
    public function publicIndex(Request $request, string $resource): JsonResponse
    {
        $model = $this->model($resource);
        $search = ['sometimes', 'nullable', 'string', 'min:2', 'max:100'];
        $filters = $request->validate(match ($resource) {
            'regions' => ['parent_id' => ['sometimes', 'nullable', 'uuid'], 'kind' => ['sometimes', 'nullable', 'string', Rule::in(Region::KINDS)], 'q' => $search],
            'neighborhoods' => ['region_id' => ['sometimes', 'nullable', 'uuid'], 'q' => $search],
            default => [],
        });

        $query = $model::query()->where('is_active', true)->orderBy('display_order')->orderBy('name_ar');
        foreach (['parent_id', 'kind', 'region_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        if (isset($filters['q'])) {
            // LIKE wildcards in the term are literal, so a search cannot widen itself.
            $term = '%'.addcslashes(trim((string) $filters['q']), '%_\\').'%';
            $query->where(fn ($names) => $names->where('name_ar', 'like', $term)->orWhere('name_en', 'like', $term));
        }

        return ApiResponse::success($request, ['items' => CatalogRecordResource::collection($query->limit(500)->get())->resolve($request)]);
    }

    public function formSchema(Request $request, PropertyType $propertyType): JsonResponse
    {
        abort_unless($propertyType->is_active, 404);
        $attributes = $propertyType->attributes()->where('catalog_attribute_definitions.is_active', true)
            ->with(['options' => fn ($query) => $query->where('is_active', true)->orderBy('display_order')])
            ->orderByPivot('display_order')->get();

        return ApiResponse::success($request, ['property_type' => $propertyType, 'attributes' => $attributes]);
    }

    /**
     * Staff list of a catalog resource, inactive rows included. Optional
     * filters: `search` (code or either name/label), `is_active`, and the
     * parent of each resource (`parent_id`/`kind` for regions, `region_id` for
     * neighborhoods, `attribute_definition_id` for attribute options).
     */
    public function index(Request $request, string $resource): JsonResponse
    {
        $model = $this->model($resource);
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'min:2', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ] + match ($resource) {
            'regions' => ['parent_id' => ['sometimes', 'uuid'], 'kind' => ['sometimes', Rule::in(Region::KINDS)]],
            'neighborhoods' => ['region_id' => ['sometimes', 'uuid']],
            'attribute-options' => ['attribute_definition_id' => ['sometimes', 'uuid']],
            default => [],
        });

        /**
         * Attribute definitions have no display_order column: their order lives
         * on the property-type mapping. SQLite would read the unknown column as
         * a string literal, so only MySQL/MariaDB exposed the failure.
         */
        $query = $resource === 'attributes'
            ? $model::query()->orderBy('code')
            : $model::query()->orderBy('display_order')->orderBy('code');
        foreach (['parent_id', 'kind', 'region_id', 'attribute_definition_id'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }
        if (array_key_exists('is_active', $filters)) {
            $query->where('is_active', $request->boolean('is_active'));
        }
        if (isset($filters['search'])) {
            $term = '%'.addcslashes(trim((string) $filters['search']), '%_\\').'%';
            $names = in_array($resource, ['attributes', 'attribute-options'], true) ? ['label_ar', 'label_en'] : ['name_ar', 'name_en'];
            $query->where(fn ($matches) => $matches->where('code', 'like', $term)
                ->orWhere($names[0], 'like', $term)->orWhere($names[1], 'like', $term));
        }

        // Same paginator envelope as before; each record in its documented shape.
        $page = $query->paginate(PageSize::from($request, 50));
        $page->through(fn (Model $record): array => (new CatalogRecordResource($record))->resolve($request));

        return ApiResponse::success($request, ['items' => $page]);
    }

    public function store(Request $request, string $resource): JsonResponse
    {
        $model = $this->model($resource);
        $record = DB::transaction(function () use ($request, $resource, $model): Model {
            $record = $model::query()->create($this->validated($request, $resource));
            $this->audit->record('catalog.created', $request->user('staff'), 'catalog_'.$resource, (string) $record->getKey(), after: $record->refresh()->toArray());

            return $record;
        });

        return ApiResponse::success($request, ['item' => (new CatalogRecordResource($record->refresh()))->resolve($request)], 201);
    }

    public function update(Request $request, string $resource, string $id): JsonResponse
    {
        $model = $this->model($resource);
        $record = DB::transaction(function () use ($request, $resource, $id, $model): Model {
            $record = $model::query()->lockForUpdate()->findOrFail($id);
            $data = $this->validated($request, $resource, $record);
            if ($record instanceof AttributeDefinition && isset($data['value_type']) && $data['value_type'] !== $record->value_type
                && DB::table('catalog_property_type_attributes')->where('attribute_definition_id', $record->id)->exists()) {
                throw ValidationException::withMessages(['value_type' => 'A mapped attribute value type cannot be changed.']);
            }
            $before = $record->toArray();
            $record->fill($data)->save();
            $this->audit->record('catalog.updated', $request->user('staff'), 'catalog_'.$resource, (string) $record->getKey(), before: $before, after: $record->toArray());

            return $record;
        });

        return ApiResponse::success($request, ['item' => (new CatalogRecordResource($record))->resolve($request)]);
    }

    /**
     * Staff read of a property type's attribute mappings, in the shape of the
     * public form schema but with inactive types, attributes and options
     * included, so the mapping screen shows everything it can change.
     */
    public function attributeMappings(Request $request, PropertyType $propertyType): JsonResponse
    {
        $attributes = $propertyType->attributes()
            ->with(['options' => fn ($query) => $query->orderBy('display_order')->orderBy('code')])
            ->orderByPivot('display_order')->orderBy('catalog_attribute_definitions.code')->get();

        return ApiResponse::success($request, ['property_type' => $propertyType, 'attributes' => $attributes]);
    }

    public function mapAttribute(Request $request, PropertyType $propertyType): JsonResponse
    {
        $data = $request->validate([
            'attribute_definition_id' => ['required', 'uuid', 'exists:catalog_attribute_definitions,id'],
            'is_required' => ['required', 'boolean'], 'is_filterable' => ['required', 'boolean'],
            'display_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'validation_overrides' => ['nullable', 'array'],
        ]);
        $attribute = AttributeDefinition::findOrFail($data['attribute_definition_id']);
        $overrides = $data['validation_overrides'] ?? [];
        $allowedOverrides = match ($attribute->value_type) {
            'numeric' => ['numeric_min', 'numeric_max'],
            'text' => ['text_min_length', 'text_max_length'],
            default => [],
        };
        if (array_diff(array_keys($overrides), $allowedOverrides) !== []) {
            throw ValidationException::withMessages(['validation_overrides' => 'Validation overrides must match the attribute value type.']);
        }
        DB::transaction(function () use ($request, $propertyType, $data): void {
            $key = ['property_type_id' => $propertyType->id, 'attribute_definition_id' => $data['attribute_definition_id']];
            $values = ['is_required' => $data['is_required'], 'is_filterable' => $data['is_filterable'], 'display_order' => $data['display_order'], 'validation_overrides' => isset($data['validation_overrides']) ? json_encode($data['validation_overrides'], JSON_THROW_ON_ERROR) : null, 'updated_at' => now()];
            $existing = DB::table('catalog_property_type_attributes')->where($key)->lockForUpdate()->first();
            $before = $existing === null ? [] : [
                'is_required' => (bool) $existing->is_required, 'is_filterable' => (bool) $existing->is_filterable,
                'display_order' => (int) $existing->display_order,
                'validation_overrides' => is_string($existing->validation_overrides) ? json_decode($existing->validation_overrides, true) : null,
            ];
            if ($existing) {
                DB::table('catalog_property_type_attributes')->where($key)->update($values);
            } else {
                DB::table('catalog_property_type_attributes')->insert($key + $values + ['id' => (string) str()->uuid(), 'created_at' => now()]);
            }
            $this->audit->record('catalog.attribute_mapping_changed', $request->user('staff'), 'property_type', (string) $propertyType->id,
                ['attribute_definition_id' => $data['attribute_definition_id'], 'created' => $existing === null], $before, [
                    'is_required' => (bool) $data['is_required'], 'is_filterable' => (bool) $data['is_filterable'],
                    'display_order' => (int) $data['display_order'], 'validation_overrides' => $data['validation_overrides'] ?? null,
                ]);
        });

        // The staff read, so mapping an inactive type (not yet public) answers with its mappings too.
        return $this->attributeMappings($request, $propertyType->refresh());
    }

    /** @return class-string<Model> */
    private function model(string $resource): string
    {
        return match ($resource) {
            'regions' => Region::class, 'neighborhoods' => Neighborhood::class,
            'property-types' => PropertyType::class, 'property-purposes' => PropertyPurpose::class,
            'attributes' => AttributeDefinition::class, 'attribute-options' => AttributeOption::class,
            default => abort(404),
        };
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, string $resource, ?Model $record = null): array
    {
        $table = $record?->getTable() ?? (new ($this->model($resource)))->getTable();
        $id = $record?->getKey();
        $presence = $record ? 'sometimes' : 'required';
        $common = ['code' => [$presence, 'string', 'max:80', 'regex:/^[a-z0-9][a-z0-9_-]*$/', Rule::unique($table, 'code')->ignore($id)], 'display_order' => ['sometimes', 'integer', 'min:0', 'max:10000'], 'is_active' => ['sometimes', 'boolean']];
        $rules = match ($resource) {
            'regions' => $common + ['parent_id' => ['nullable', 'uuid', 'exists:catalog_regions,id'], 'name_ar' => [$presence, 'string', 'max:160'], 'name_en' => [$presence, 'string', 'max:160'], 'kind' => [$presence, Rule::in(['region', 'city', 'district'])]],
            'neighborhoods' => $common + ['region_id' => [$presence, 'uuid', 'exists:catalog_regions,id'], 'name_ar' => [$presence, 'string', 'max:160', Rule::unique($table, 'name_ar')->where(fn ($query) => $query->where('region_id', $request->input('region_id', $record?->getAttribute('region_id'))))->ignore($id)], 'name_en' => [$presence, 'string', 'max:160', Rule::unique($table, 'name_en')->where(fn ($query) => $query->where('region_id', $request->input('region_id', $record?->getAttribute('region_id'))))->ignore($id)]],
            'property-types' => $common + ['name_ar' => [$presence, 'string', 'max:160'], 'name_en' => [$presence, 'string', 'max:160'], 'description' => ['nullable', 'string', 'max:3000'], 'icon_key' => ['nullable', 'string', 'max:120']],
            'property-purposes' => $common + ['name_ar' => [$presence, 'string', 'max:160'], 'name_en' => [$presence, 'string', 'max:160']],
            // An attribute's order lives on its property-type mapping; the definition has no such column.
            'attributes' => ['display_order' => ['prohibited']] + $common + ['label_ar' => [$presence, 'string', 'max:160'], 'label_en' => [$presence, 'string', 'max:160'], 'value_type' => [$presence, Rule::in(['numeric', 'text', 'select', 'boolean'])], 'unit' => ['nullable', 'string', 'max:40'], 'numeric_min' => ['nullable', 'numeric'], 'numeric_max' => ['nullable', 'numeric', 'gte:numeric_min'], 'text_min_length' => ['nullable', 'integer', 'min:0'], 'text_max_length' => ['nullable', 'integer', 'gte:text_min_length', 'max:10000'], 'display_group' => ['sometimes', 'string', Rule::in(AttributeDefinition::DISPLAY_GROUPS)], 'icon_key' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_.-]+$/']],
            'attribute-options' => $common + ['attribute_definition_id' => [$presence, 'uuid', 'exists:catalog_attribute_definitions,id'], 'label_ar' => [$presence, 'string', 'max:160'], 'label_en' => [$presence, 'string', 'max:160']],
            default => [],
        };

        $data = $request->validate($rules);
        if ($resource === 'regions' && $record instanceof Region && isset($data['parent_id'])) {
            $this->assertRegionParent($record, (string) $data['parent_id']);
        }
        if ($resource === 'attributes') {
            $valueType = $data['value_type'] ?? $record?->getAttribute('value_type');
            $typedFields = [
                'numeric' => ['unit', 'numeric_min', 'numeric_max'],
                'text' => ['text_min_length', 'text_max_length'],
                'select' => [], 'boolean' => [],
            ];
            $suppliedTypedFields = array_intersect(array_keys($data), ['unit', 'numeric_min', 'numeric_max', 'text_min_length', 'text_max_length']);
            if (array_diff($suppliedTypedFields, $typedFields[$valueType] ?? []) !== []) {
                throw ValidationException::withMessages(['value_type' => 'Validation fields must match the attribute value type.']);
            }
        }
        if ($resource === 'attribute-options') {
            $definitionId = $data['attribute_definition_id'] ?? $record?->getAttribute('attribute_definition_id');
            $definition = AttributeDefinition::findOrFail($definitionId);
            if ($definition->value_type !== 'select') {
                throw ValidationException::withMessages(['attribute_definition_id' => 'Options are allowed only for select attributes.']);
            }
        }

        return $data;
    }

    /**
     * A governorate is the top of the tree, and a region cannot sit under
     * itself or under one of its own sub-regions: walking up from the new
     * parent must never reach the region being moved.
     */
    private function assertRegionParent(Region $region, string $parentId): void
    {
        if ($region->kind === 'governorate') {
            throw ValidationException::withMessages(['parent_id' => 'A governorate has no parent region.']);
        }

        $ancestorId = $parentId;
        for ($depth = 0; $ancestorId !== null && $depth < 20; $depth++) {
            if ($ancestorId === $region->id) {
                throw ValidationException::withMessages(['parent_id' => 'A region cannot be placed under itself or one of its own sub-regions.']);
            }
            $ancestorId = Region::query()->whereKey($ancestorId)->value('parent_id');
        }
    }
}
