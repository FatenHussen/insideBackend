<?php

namespace Modules\Identity\Infrastructure\Integrations;

use Illuminate\Support\Facades\DB;

/**
 * Names of a stored area for profile display. Customer and office profiles
 * keep a region id from the shared catalogue without depending on the Catalog
 * module, so the catalogue is read by table name. A region's governorate is
 * its parent row; a top-level region has none. Summaries are kept for the
 * rest of the request so a page of profiles is resolved with one query.
 *
 * @phpstan-type RegionName array{id: string, name_ar: string, name_en: string}
 * @phpstan-type RegionSummary array{id: string, name_ar: string, name_en: string, governorate: RegionName|null}
 */
final class RegionDirectory
{
    /** @var array<string, RegionSummary> */
    private array $summaries = [];

    /** @return RegionSummary|null */
    public function summary(?string $regionId): ?array
    {
        if ($regionId === null || $regionId === '') {
            return null;
        }

        return $this->summaries([$regionId])[$regionId] ?? null;
    }

    /**
     * @param  iterable<int, string|null>  $regionIds
     * @return array<string, RegionSummary>
     */
    public function summaries(iterable $regionIds): array
    {
        $requested = [];
        foreach ($regionIds as $regionId) {
            if (is_string($regionId) && $regionId !== '') {
                $requested[$regionId] = true;
            }
        }
        $missing = array_keys(array_diff_key($requested, $this->summaries));

        if ($missing !== []) {
            $rows = DB::table('catalog_regions as region')
                ->leftJoin('catalog_regions as governorate', 'governorate.id', '=', 'region.parent_id')
                ->whereIn('region.id', $missing)
                ->get([
                    'region.id', 'region.name_ar', 'region.name_en',
                    'governorate.id as governorate_id', 'governorate.name_ar as governorate_name_ar', 'governorate.name_en as governorate_name_en',
                ]);

            foreach ($rows as $row) {
                $this->summaries[(string) $row->id] = [
                    'id' => (string) $row->id,
                    'name_ar' => (string) $row->name_ar,
                    'name_en' => (string) $row->name_en,
                    'governorate' => $row->governorate_id === null ? null : [
                        'id' => (string) $row->governorate_id,
                        'name_ar' => (string) $row->governorate_name_ar,
                        'name_en' => (string) $row->governorate_name_en,
                    ],
                ];
            }
        }

        return array_intersect_key($this->summaries, $requested);
    }
}
