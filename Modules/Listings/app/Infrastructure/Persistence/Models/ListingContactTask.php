<?php

namespace Modules\Listings\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * FR-LST-06 AC-3: a call the team owes an owner who did not answer the
 * availability question. The owner listing is not hidden for this reason.
 *
 * @property string $id
 * @property string $listing_id
 * @property string $availability_check_id
 * @property string $status
 * @property string|null $assigned_staff_id
 * @property string|null $resolution_note
 * @property string|null $outcome
 * @property CarbonImmutable|null $resolved_at
 * @property string|null $resolved_by
 * @property CarbonImmutable $created_at
 */
final class ListingContactTask extends Model
{
    use HasUuids;

    public const STATUS_OPEN = 'open';

    public const STATUS_DONE = 'done';

    public const OUTCOME_AVAILABLE = 'available';

    public const OUTCOME_SOLD = 'sold';

    public const OUTCOME_RENTED = 'rented';

    public const OUTCOME_NO_ANSWER = 'no_answer';

    /** @var list<string> */
    public const OUTCOMES = [self::OUTCOME_AVAILABLE, self::OUTCOME_SOLD, self::OUTCOME_RENTED, self::OUTCOME_NO_ANSWER];

    protected $guarded = ['id'];

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    protected function casts(): array
    {
        return ['resolved_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
