<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * D2 — FR-OFC-08: one listing an office asked INSIDE to publish on its social
 * accounts, tracked new → scheduled → published (with the post link).
 *
 * @property string $id
 * @property string $reference
 * @property string $organization_id
 * @property string $subscription_id
 * @property string $listing_id
 * @property string $requested_by
 * @property CarbonImmutable $period_start
 * @property CarbonImmutable $period_end
 * @property string $status
 * @property CarbonImmutable|null $scheduled_for
 * @property string|null $post_url
 * @property CarbonImmutable|null $published_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $handled_by
 * @property string|null $staff_note
 * @property CarbonImmutable $created_at
 */
final class SocialPublicationRequest extends Model
{
    use HasUuids;

    public const STATUS_NEW = 'new';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_PUBLISHED = 'published';

    /** Withdrawn by the office before scheduling; the unit returns to the month's quota. */
    public const STATUS_CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_start' => 'immutable_datetime',
            'period_end' => 'immutable_datetime',
            'scheduled_for' => 'immutable_datetime',
            'published_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
