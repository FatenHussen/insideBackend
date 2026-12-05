<?php

namespace Modules\Notifications\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-ADM-09 targeted notification to a segment, sent now or on a schedule.
 *
 * @property string $id
 * @property string $category
 * @property string $title_ar
 * @property string $title_en
 * @property string $body_ar
 * @property string $body_en
 * @property array<string, mixed> $audience
 * @property array<string, string>|null $deep_link
 * @property string $status
 * @property CarbonImmutable|null $scheduled_at
 * @property CarbonImmutable|null $dispatch_started_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $cancelled_at
 * @property int $recipients_count
 * @property string $created_by
 * @property string|null $sent_by
 * @property CarbonImmutable $created_at
 */
final class NotificationCampaign extends Model
{
    use HasUuids;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'audience' => 'array',
            'deep_link' => 'array',
            'recipients_count' => 'integer',
            'scheduled_at' => 'immutable_datetime',
            'dispatch_started_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
