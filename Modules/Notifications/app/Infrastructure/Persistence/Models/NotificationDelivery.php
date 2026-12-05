<?php

namespace Modules\Notifications\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One channel delivery attempt record for a notification. Unique per
 * notification and channel, so a retried job finds the existing record.
 *
 * @property string $id
 * @property string $notification_id
 * @property string $channel
 * @property string $status
 * @property int $attempts
 * @property string|null $provider_reference
 * @property string|null $last_error
 * @property CarbonImmutable|null $completed_at
 */
final class NotificationDelivery extends Model
{
    use HasUuids;

    public const CHANNEL_PUSH = 'push';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    /** No configured provider or no registered device: nothing was sent. */
    public const STATUS_SKIPPED = 'skipped';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'completed_at' => 'immutable_datetime'];
    }
}
