<?php

namespace Modules\Notifications\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One rendered notification in a customer's or staff member's inbox.
 *
 * @property string $id
 * @property string $recipient_type
 * @property string $recipient_id
 * @property string $type
 * @property string $category
 * @property string $title_ar
 * @property string $title_en
 * @property string $body_ar
 * @property string $body_en
 * @property array<string, mixed> $data
 * @property string|null $dedupe_hash
 * @property string|null $campaign_id
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable $created_at
 */
final class InboxNotification extends Model
{
    use HasUuids;

    public const RECIPIENT_CUSTOMER = 'customer';

    public const RECIPIENT_STAFF = 'staff';

    public const CATEGORY_OPERATIONAL = 'operational';

    public const CATEGORY_MARKETING = 'marketing';

    public const UPDATED_AT = null;

    protected $table = 'notifications_inbox';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'read_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
