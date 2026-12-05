<?php

namespace Modules\Listings\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-LST-06 periodic "is it still available?" question, one per listing and
 * cycle.
 *
 * @property string $id
 * @property string $listing_id
 * @property int $cycle_number
 * @property CarbonImmutable $asked_at
 * @property CarbonImmutable $respond_by
 * @property CarbonImmutable|null $responded_at
 * @property string|null $response
 * @property string|null $outcome
 * @property CarbonImmutable|null $outcome_at
 */
final class ListingAvailabilityCheck extends Model
{
    use HasUuids;

    public const RESPONSE_AVAILABLE = 'available';

    public const OUTCOME_HIDDEN = 'hidden';

    public const OUTCOME_CONTACT_TASK = 'contact_task_created';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'cycle_number' => 'integer',
            'asked_at' => 'immutable_datetime',
            'respond_by' => 'immutable_datetime',
            'responded_at' => 'immutable_datetime',
            'outcome_at' => 'immutable_datetime',
        ];
    }
}
