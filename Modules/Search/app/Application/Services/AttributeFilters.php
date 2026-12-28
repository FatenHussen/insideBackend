<?php

namespace Modules\Search\Application\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Infrastructure\Persistence\Models\AttributeDefinition;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingAttributeValue;

/**
 * FR-SRCH-02: filters on the type-specific attributes an administrator marked
 * filterable for a property type, so a new attribute becomes a search filter
 * without an app release.
 *
 * The client sends `attributes[<code>]` with a value shaped by the attribute's
 * value type: option codes for a select (a list or a comma-separated string),
 * a boolean for a yes/no attribute, or `min`/`max` bounds for a number. Text
 * attributes are never filterable. An attribute is accepted only while it is
 * active and mapped as filterable to a chosen property type, or to any active
 * type when none is chosen, so a disabled attribute cannot probe the data set.
 *
 * @phpstan-type OptionsCriterion array{definition_id: string, kind: 'options', option_ids: list<string>}
 * @phpstan-type BooleanCriterion array{definition_id: string, kind: 'boolean', value: bool}
 * @phpstan-type RangeCriterion array{definition_id: string, kind: 'range', min: string|null, max: string|null}
 * @phpstan-type Criterion OptionsCriterion|BooleanCriterion|RangeCriterion
 */
final class AttributeFilters
{
    /** At most this many attribute filters in one search. */
    public const MAX_FILTERS = 15;

    /** At most this many option codes for one select attribute. */
    private const MAX_OPTIONS = 20;

    /**
     * Resolves the request input into query criteria, collecting a message per
     * rejected attribute instead of throwing so the request can report them all.
     *
     * @param  array<array-key, mixed>  $input
     * @param  list<string>  $propertyTypeIds
     * @return array{criteria: list<Criterion>, errors: array<string, string>}
     */
    public function resolve(array $input, array $propertyTypeIds = []): array
    {
        $criteria = [];
        $errors = [];
        if ($input === []) {
            return ['criteria' => [], 'errors' => []];
        }

        $codes = array_map('strval', array_keys($input));
        $filterable = $this->filterableDefinitions($codes, $propertyTypeIds);

        foreach ($input as $code => $value) {
            $code = (string) $code;
            $key = 'attributes.'.$code;
            $definition = $filterable[$code] ?? null;
            if ($definition === null) {
                $errors[$key] = 'This attribute is not a filter for the chosen property type.';

                continue;
            }

            $criterion = match ($definition->value_type) {
                'select' => $this->options($definition, $value),
                'boolean' => $this->boolean($definition, $value),
                'numeric' => $this->range($definition, $value),
                default => null,
            };

            if ($criterion === null) {
                $errors[$key] = 'The value does not match this attribute.';

                continue;
            }
            $criteria[] = $criterion;
        }

        return ['criteria' => $criteria, 'errors' => $errors];
    }

    /**
     * Each criterion narrows the result: a listing must hold a matching value
     * for every attribute filtered on.
     *
     * @param  Builder<Listing>  $query
     * @param  list<Criterion>  $criteria
     */
    public function apply(Builder $query, array $criteria): void
    {
        foreach ($criteria as $criterion) {
            if ($criterion['kind'] === 'boolean' && $criterion['value'] === false) {
                // «No pool» also matches a listing that never stated it.
                $query->whereDoesntHave('attributeValues', fn (Builder $values) => $values
                    ->where('attribute_definition_id', $criterion['definition_id'])->where('boolean_value', true));

                continue;
            }

            $query->whereHas('attributeValues', function (Builder $values) use ($criterion): void {
                $values->where('attribute_definition_id', $criterion['definition_id']);
                match ($criterion['kind']) {
                    'options' => $values->whereIn('option_id', $criterion['option_ids']),
                    'boolean' => $values->where('boolean_value', true),
                    'range' => $this->bound($values, $criterion['min'], $criterion['max']),
                };
            });
        }
    }

    /**
     * @param  Builder<ListingAttributeValue>  $values
     */
    private function bound(Builder $values, ?string $min, ?string $max): void
    {
        if ($min !== null) {
            $values->where('numeric_value', '>=', $min);
        }
        if ($max !== null) {
            $values->where('numeric_value', '<=', $max);
        }
    }

    /**
     * @param  list<string>  $codes
     * @param  list<string>  $propertyTypeIds
     * @return array<string, AttributeDefinition>
     */
    private function filterableDefinitions(array $codes, array $propertyTypeIds): array
    {
        $mappings = DB::table('catalog_property_type_attributes')
            ->join('catalog_property_types', 'catalog_property_types.id', '=', 'catalog_property_type_attributes.property_type_id')
            ->where('catalog_property_type_attributes.is_filterable', true)
            ->where('catalog_property_types.is_active', true)
            ->when($propertyTypeIds !== [], fn ($query) => $query->whereIn('catalog_property_types.id', $propertyTypeIds))
            ->select('catalog_property_type_attributes.attribute_definition_id');

        return AttributeDefinition::query()
            ->whereIn('code', $codes)
            ->where('is_active', true)
            ->whereIn('id', $mappings)
            ->get()
            ->keyBy('code')
            ->all();
    }

    /** @return OptionsCriterion|null */
    private function options(AttributeDefinition $definition, mixed $value): ?array
    {
        $codes = is_string($value) ? explode(',', $value) : $value;
        if (! is_array($codes) || $codes === [] || count($codes) > self::MAX_OPTIONS) {
            return null;
        }
        $codes = array_values(array_unique(array_map(fn (mixed $code): string => is_scalar($code) ? trim((string) $code) : '', $codes)));

        $optionIds = $definition->options()->where('is_active', true)->whereIn('code', $codes)->pluck('id')->map(fn (mixed $id): string => (string) $id)->all();

        // Every code must name an active option, so a typo is reported rather than silently ignored.
        return count($optionIds) === count($codes) ? ['definition_id' => $definition->id, 'kind' => 'options', 'option_ids' => $optionIds] : null;
    }

    /** @return BooleanCriterion|null */
    private function boolean(AttributeDefinition $definition, mixed $value): ?array
    {
        $flag = is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        return $flag === null ? null : ['definition_id' => $definition->id, 'kind' => 'boolean', 'value' => $flag];
    }

    /** @return RangeCriterion|null */
    private function range(AttributeDefinition $definition, mixed $value): ?array
    {
        if (! is_array($value) || array_diff(array_keys($value), ['min', 'max']) !== []) {
            return null;
        }
        $min = $value['min'] ?? null;
        $max = $value['max'] ?? null;
        foreach ([$min, $max] as $bound) {
            if ($bound !== null && ! is_numeric($bound)) {
                return null;
            }
        }
        if (($min === null && $max === null) || ($min !== null && $max !== null && (float) $max < (float) $min)) {
            return null;
        }

        return [
            'definition_id' => $definition->id, 'kind' => 'range',
            'min' => $min === null ? null : (string) $min, 'max' => $max === null ? null : (string) $max,
        ];
    }
}
