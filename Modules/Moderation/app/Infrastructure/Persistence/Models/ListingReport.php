<?php

namespace Modules\Moderation\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-SRCH-09: a user's report about a listing.
 *
 * @property string $id
 * @property string $listing_id
 * @property string $reporter_user_id
 * @property string $reason
 * @property string|null $description
 * @property string $status
 * @property string|null $resolution
 * @property string|null $resolution_note
 * @property string|null $resolved_by
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable $created_at
 */
final class ListingReport extends Model
{
    use HasUuids;

    /** FR-SRCH-09 AC-1 reasons. */
    public const REASONS = ['unavailable', 'incorrect_price', 'images_not_matching', 'duplicate', 'suspected_fraud', 'other'];

    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED = 'resolved';

    public const RESOLUTION_DISMISSED = 'dismissed';

    public const RESOLUTION_LISTING_HIDDEN = 'listing_hidden';

    protected $table = 'moderation_listing_reports';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resolved_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
