<?php

namespace Modules\PropertyRequests\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * A published listing that satisfies an accepted request's criteria
 * (FR-REQ-04). A listing leaving the public scope is marked removed rather than
 * deleted, so a restore re-activates the same row without a second "new" mark.
 *
 * @property string $id
 * @property string $request_id
 * @property string $listing_id
 * @property int $score
 * @property CarbonImmutable $matched_at
 * @property CarbonImmutable|null $removed_at
 * @property string|null $removed_reason
 * @property CarbonImmutable|null $notified_at
 * @property CarbonImmutable|null $seen_at
 * @property-read Listing|null $listing
 * @property-read PropertyRequest|null $request
 */
final class PropertyRequestMatch extends Model
{
    use HasUuids;

    protected $table = 'property_request_matches';

    protected $guarded = ['id'];

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    /** @return BelongsTo<PropertyRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(PropertyRequest::class, 'request_id');
    }

    protected function casts(): array
    {
        return [
            'score' => 'integer',
            'matched_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
            'notified_at' => 'immutable_datetime',
            'seen_at' => 'immutable_datetime',
        ];
    }
}
