<?php

namespace Modules\Listings\Application\Services;

use Illuminate\Support\Facades\DB;
use Modules\Listings\Infrastructure\Persistence\Models\ListingRevision;

/**
 * The publish wizard has no title field (screens 08-1..08-4): a draft without
 * a title gets one built from its catalog choices, "<type> <purpose> في
 * <neighborhood or region>", e.g. "شقة للبيع في المزة". Sale and rent read as
 * "للبيع" / "للإيجار"; any other purpose uses its Arabic name. Catalog names
 * are read by table, as Listings consumes Catalog's reference data only.
 *
 * @phpstan-import-type Payload from ListingRevision
 */
final class ListingTitleGenerator
{
    /** The listing title column holds 200 characters. */
    private const MAXIMUM_LENGTH = 200;

    /** @var array<string, string> */
    private const PURPOSE_PHRASES = ['sale' => 'للبيع', 'rent' => 'للإيجار'];

    /**
     * The generated title for a payload, or null when the type or purpose is
     * not chosen yet. Without a location the title is "<type> <purpose>".
     *
     * @param  Payload  $payload
     */
    public function for(array $payload): ?string
    {
        $type = $this->nameOf('catalog_property_types', $payload['property_type_id'] ?? null);
        $purpose = empty($payload['purpose_id']) ? null
            : DB::table('catalog_property_purposes')->where('id', $payload['purpose_id'])->first(['code', 'name_ar']);
        if ($type === null || $purpose === null) {
            return null;
        }

        $title = $type.' '.(self::PURPOSE_PHRASES[(string) $purpose->code] ?? (string) $purpose->name_ar);
        $location = $this->nameOf('catalog_neighborhoods', $payload['neighborhood_id'] ?? null)
            ?? $this->nameOf('catalog_regions', $payload['region_id'] ?? null);
        if ($location !== null) {
            $title .= ' في '.$location;
        }

        return mb_substr($title, 0, self::MAXIMUM_LENGTH);
    }

    private function nameOf(string $table, ?string $id): ?string
    {
        if ($id === null || $id === '') {
            return null;
        }
        $name = DB::table($table)->where('id', $id)->value('name_ar');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
