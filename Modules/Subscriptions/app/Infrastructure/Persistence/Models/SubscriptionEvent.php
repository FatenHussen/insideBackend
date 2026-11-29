<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only lifecycle timeline of one subscription: claimed, activated,
 * expired, restored. Written alongside the audit log, which records the actor.
 *
 * @property string $id
 * @property string $subscription_id
 * @property string $event
 * @property array<string, mixed>|null $metadata
 * @property CarbonImmutable $occurred_at
 */
final class SubscriptionEvent extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'immutable_datetime'];
    }
}
