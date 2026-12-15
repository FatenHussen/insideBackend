<?php

namespace Modules\PropertyRequests\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;

/**
 * A property the team sent to a seeker as an offer (FR-REQ-05, UC-38). The
 * listing link is kept even after the listing leaves the public scope, so the
 * offer can show as "no longer available" without response actions (UC-14 E1).
 *
 * @property string $id
 * @property string $request_id
 * @property string $listing_id
 * @property string $batch_id
 * @property string|null $note
 * @property string $sent_by
 * @property CarbonImmutable $sent_at
 * @property string|null $response
 * @property string|null $response_reason_code
 * @property string|null $response_reason
 * @property CarbonImmutable|null $responded_at
 * @property-read Listing|null $listing
 * @property-read StaffUser|null $sender
 */
final class PropertyRequestOffer extends Model
{
    use HasUuids;

    public const RESPONSE_WANT_VIEWING = 'want_viewing';

    public const RESPONSE_NOT_SUITABLE = 'not_suitable';

    /** @var list<string> */
    public const RESPONSES = [self::RESPONSE_WANT_VIEWING, self::RESPONSE_NOT_SUITABLE];

    /**
     * The optional reasons offered with "not suitable" (السعر، الموقع، المساحة،
     * حالة العقار، سبب آخر).
     *
     * @var list<string>
     */
    public const RESPONSE_REASON_CODES = ['price', 'location', 'size', 'condition', 'other'];

    protected $table = 'property_request_offers';

    protected $guarded = ['id'];

    /** @return BelongsTo<Listing, $this> */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    /** @return BelongsTo<StaffUser, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(StaffUser::class, 'sent_by');
    }

    /** UC-14 E1: an offer is actionable only while its listing is public. */
    public function isAvailable(): bool
    {
        return $this->listing instanceof Listing && $this->listing->isPubliclyVisible();
    }

    protected function casts(): array
    {
        return [
            'sent_at' => 'immutable_datetime',
            'responded_at' => 'immutable_datetime',
        ];
    }
}
