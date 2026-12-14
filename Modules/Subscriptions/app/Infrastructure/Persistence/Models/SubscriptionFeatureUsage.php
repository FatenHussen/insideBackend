<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One consumption of a featured-listing credit or social publication quota
 * unit. The idempotency key is unique per subscription and feature, so a
 * retried request cannot deduct the allowance twice.
 *
 * @property string $id
 * @property string $subscription_id
 * @property string $feature
 * @property int $quantity
 * @property string $idempotency_key
 * @property CarbonImmutable $consumed_at
 * @property CarbonImmutable|null $reversed_at
 * @property string|null $reversal_reason
 */
final class SubscriptionFeatureUsage extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'consumed_at' => 'immutable_datetime', 'reversed_at' => 'immutable_datetime'];
    }
}
