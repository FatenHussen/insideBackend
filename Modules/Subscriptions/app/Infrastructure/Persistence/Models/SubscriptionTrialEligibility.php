<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The one-time trial claim (FR-OFC-02 AC-1). Keyed by the canonical
 * registration hash when the office has one, so a fresh account for the same
 * registration cannot claim a second trial, and by the owner's account in
 * every case, since the number is optional at approval.
 *
 * @property string $id
 * @property string|null $commercial_registration_hash
 * @property string|null $owner_user_id
 * @property string $organization_id
 * @property string|null $claimed_subscription_id
 * @property CarbonImmutable $claimed_at
 */
final class SubscriptionTrialEligibility extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['claimed_at' => 'immutable_datetime'];
    }
}
