<?php

namespace Modules\Settings\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Settings\Infrastructure\Persistence\Models\ExchangeRate;

/**
 * An effective-dated exchange rate in its documented, closed shape
 * (DASHBOARD_API §18). Values keep the model's serialization: `rate` is an
 * exact decimal string and dates are ISO 8601 UTC.
 *
 * @mixin ExchangeRate
 */
final class ExchangeRateResource extends JsonResource
{
    private const FIELDS = ['id', 'base_currency', 'quote_currency', 'rate', 'effective_at', 'created_by', 'reason', 'created_at', 'updated_at'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ExchangeRate $rate */
        $rate = $this->resource;

        $values = $rate->attributesToArray();

        return array_combine(self::FIELDS, array_map(fn (string $field): mixed => $values[$field] ?? null, self::FIELDS));
    }
}
