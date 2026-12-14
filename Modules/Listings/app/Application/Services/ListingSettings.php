<?php

namespace Modules\Listings\Application\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Administrator-managed listing operational values.
 *
 * The 30-day availability interval and 7-day response window come from
 * FR-LST-06. The featuring duration is "set by the administration"
 * (FR-LST-09 AC-1); its 7-day default is an engineering placeholder until the
 * administrator saves a value. The owner limit of three active listings is a
 * requirement (FR-LST-08), not a setting, and is deliberately absent here.
 *
 * @phpstan-type Values array{availability_interval_days: int, availability_response_days: int, featured_duration_days: int}
 */
final class ListingSettings
{
    /** @var array<string, array{default: int, min: int, max: int}> */
    public const SCHEMA = [
        'availability_interval_days' => ['default' => 30, 'min' => 7, 'max' => 180],
        'availability_response_days' => ['default' => 7, 'min' => 1, 'max' => 30],
        'featured_duration_days' => ['default' => 7, 'min' => 1, 'max' => 90],
    ];

    /** @return Values */
    public function all(): array
    {
        $stored = DB::table('listing_settings')->pluck('value', 'key')->all();
        $values = [];

        foreach (self::SCHEMA as $key => $definition) {
            $value = isset($stored[$key]) ? json_decode((string) $stored[$key], true) : null;
            $values[$key] = is_int($value) ? $value : $definition['default'];
        }

        /** @var Values $values */
        return $values;
    }

    public function get(string $key): int
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("Unknown listing setting [$key].");
    }

    /**
     * @param  array<string, int>  $values
     * @return array{before: Values, after: Values}
     */
    public function update(array $values, string $staffId): array
    {
        $before = $this->all();

        foreach ($values as $key => $value) {
            if (! isset(self::SCHEMA[$key])) {
                throw new InvalidArgumentException("Unknown listing setting [$key].");
            }
            DB::table('listing_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_by' => $staffId, 'updated_at' => now(), 'created_at' => now()],
            );
        }

        return ['before' => $before, 'after' => $this->all()];
    }
}
