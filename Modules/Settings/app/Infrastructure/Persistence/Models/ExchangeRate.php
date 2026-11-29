<?php

namespace Modules\Settings\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $base_currency
 * @property string $quote_currency
 * @property string $rate
 * @property CarbonImmutable $effective_at
 */
final class ExchangeRate extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:10', 'effective_at' => 'immutable_datetime'];
    }
}
