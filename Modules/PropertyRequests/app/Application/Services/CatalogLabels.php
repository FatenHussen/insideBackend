<?php

namespace Modules\PropertyRequests\Application\Services;

use Modules\Catalog\Infrastructure\Persistence\Models\Neighborhood;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyPurpose;
use Modules\Catalog\Infrastructure\Persistence\Models\PropertyType;
use Modules\Catalog\Infrastructure\Persistence\Models\Region;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\PropertyRequests\Infrastructure\Persistence\Models\PropertyRequest;

/**
 * Display names of the catalog entries a request or a matched listing points
 * at (type, purpose, region, neighborhood), so a card can read "شقة · بيع ·
 * المزة" without a second catalog call. Inactive entries keep their names.
 *
 * Bound once per request lifecycle: a list primes every id it shows in at most
 * four queries, and an id that was not primed is loaded on first use, so a
 * resource never costs a query per row.
 *
 * @phpstan-type CodedLabel array{id: string, code: string, name_ar: string, name_en: string}
 * @phpstan-type PlaceLabel array{id: string, name_ar: string, name_en: string}
 * @phpstan-type Labels array{property_type: CodedLabel|null, purpose: CodedLabel|null, region: PlaceLabel|null, neighborhood: PlaceLabel|null}
 */
final class CatalogLabels
{
    /** @var array<string, CodedLabel|null> */
    private array $propertyTypes = [];

    /** @var array<string, CodedLabel|null> */
    private array $purposes = [];

    /** @var array<string, PlaceLabel|null> */
    private array $regions = [];

    /** @var array<string, PlaceLabel|null> */
    private array $neighborhoods = [];

    /**
     * Load, in one query per kind, every label the given rows need and that
     * is not loaded yet. Null rows (an offer whose listing is gone) are skipped.
     *
     * @param  iterable<PropertyRequest|Listing|null>  $subjects
     */
    public function prime(iterable $subjects): void
    {
        $ids = ['property_type_id' => [], 'purpose_id' => [], 'region_id' => [], 'neighborhood_id' => []];
        foreach ($subjects as $subject) {
            if ($subject === null) {
                continue;
            }
            foreach (array_keys($ids) as $column) {
                $id = $subject->getAttribute($column);
                if (is_string($id)) {
                    $ids[$column][$id] = $id;
                }
            }
        }

        $this->propertyTypes += $this->codedLabels(PropertyType::class, array_diff_key($ids['property_type_id'], $this->propertyTypes));
        $this->purposes += $this->codedLabels(PropertyPurpose::class, array_diff_key($ids['purpose_id'], $this->purposes));
        $this->regions += $this->placeLabels(Region::class, array_diff_key($ids['region_id'], $this->regions));
        $this->neighborhoods += $this->placeLabels(Neighborhood::class, array_diff_key($ids['neighborhood_id'], $this->neighborhoods));
    }

    /** @return Labels */
    public function for(PropertyRequest|Listing $subject): array
    {
        $this->prime([$subject]);

        return [
            'property_type' => $this->lookup($this->propertyTypes, $subject->property_type_id),
            'purpose' => $this->lookup($this->purposes, $subject->purpose_id),
            'region' => $this->lookup($this->regions, $subject->region_id),
            'neighborhood' => $this->lookup($this->neighborhoods, $subject->neighborhood_id),
        ];
    }

    /**
     * @template TLabel of array<string, string>
     *
     * @param  array<string, TLabel|null>  $labels
     * @return TLabel|null
     */
    private function lookup(array $labels, ?string $id): ?array
    {
        return $id === null ? null : ($labels[$id] ?? null);
    }

    /**
     * @param  class-string<PropertyType|PropertyPurpose>  $model
     * @param  array<string, string>  $ids
     * @return array<string, CodedLabel|null>
     */
    private function codedLabels(string $model, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $labels = array_fill_keys(array_keys($ids), null);
        foreach ($model::query()->whereKey(array_values($ids))->get(['id', 'code', 'name_ar', 'name_en']) as $row) {
            $labels[(string) $row->getKey()] = [
                'id' => (string) $row->getKey(),
                'code' => (string) $row->getAttribute('code'),
                'name_ar' => (string) $row->getAttribute('name_ar'),
                'name_en' => (string) $row->getAttribute('name_en'),
            ];
        }

        return $labels;
    }

    /**
     * @param  class-string<Region|Neighborhood>  $model
     * @param  array<string, string>  $ids
     * @return array<string, PlaceLabel|null>
     */
    private function placeLabels(string $model, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $labels = array_fill_keys(array_keys($ids), null);
        foreach ($model::query()->whereKey(array_values($ids))->get(['id', 'name_ar', 'name_en']) as $row) {
            $labels[(string) $row->getKey()] = [
                'id' => (string) $row->getKey(),
                'name_ar' => (string) $row->getAttribute('name_ar'),
                'name_en' => (string) $row->getAttribute('name_en'),
            ];
        }

        return $labels;
    }
}
