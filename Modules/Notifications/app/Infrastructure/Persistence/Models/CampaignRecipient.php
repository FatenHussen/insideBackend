<?php

namespace Modules\Notifications\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A campaign's resolved recipient, unique per campaign so a resumed dispatch
 * never notifies the same customer twice.
 *
 * @property string $id
 * @property string $campaign_id
 * @property string $user_id
 * @property string|null $notification_id
 * @property CarbonImmutable $delivered_at
 */
final class CampaignRecipient extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'notification_campaign_recipients';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['delivered_at' => 'immutable_datetime'];
    }
}
