<?php

namespace Modules\PropertyRequests\Application\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Administrator-managed property-request operational values.
 *
 * FR-REQ-04 AC-1 requires the budget to match "with an adjustable margin" but
 * gives no number. The 10% default is an ENGINEERING DEFAULT, not a business
 * requirement: until an administrator saves a value, a listing priced up to
 * 10% below the request's minimum or 10% above its maximum still matches.
 *
 * The 30-day inactivity period, the 7-day no-response window and the limit of
 * three open requests are requirements (FR-REQ-02/06, UC-15), not settings,
 * and are deliberately absent here.
 *
 * @phpstan-type Values array{match_budget_margin_percent: int}
 */
final class RequestSettings
{
    /** @var array<string, array{default: int, min: int, max: int}> */
    public const SCHEMA = [
        'match_budget_margin_percent' => ['default' => 10, 'min' => 0, 'max' => 50],
    ];

    /** @return Values */
    public function all(): array
    {
        $stored = DB::table('property_request_settings')->pluck('value', 'key')->all();
        $values = [];

        foreach (self::SCHEMA as $key => $definition) {
            $value = isset($stored[$key]) ? json_decode((string) $stored[$key], true) : null;
            $values[$key] = is_int($value) ? $value : $definition['default'];
        }

        /** @var Values $values */
        return $values;
    }

    public function budgetMarginPercent(): int
    {
        return $this->all()['match_budget_margin_percent'];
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
                throw new InvalidArgumentException("Unknown property request setting [$key].");
            }
            DB::table('property_request_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_by' => $staffId, 'updated_at' => now(), 'created_at' => now()],
            );
        }

        return ['before' => $before, 'after' => $this->all()];
    }
}
