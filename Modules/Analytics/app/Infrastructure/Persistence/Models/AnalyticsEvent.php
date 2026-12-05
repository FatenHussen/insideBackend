<?php

namespace Modules\Analytics\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One captured business fact.
 *
 * @property string $id
 * @property string $event_type
 * @property string $dedupe_hash
 * @property string|null $subject_id
 * @property array<string, scalar|null> $dimensions
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $recorded_at
 */
final class AnalyticsEvent extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dimensions' => 'array', 'occurred_at' => 'immutable_datetime', 'recorded_at' => 'immutable_datetime'];
    }
}
