<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * The once-per-commercial-registration trial claim (FR-OFC-02 AC-1). Keyed by
 * the canonical registration hash rather than the organization or user, so a
 * fresh account for the same registration cannot claim a second trial.
 *
 * @property string $id
 * @property string $commercial_registration_hash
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
