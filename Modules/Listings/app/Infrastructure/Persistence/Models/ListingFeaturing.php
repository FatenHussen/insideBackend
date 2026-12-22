<?php

namespace Modules\Listings\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-LST-09: a featuring window, drawn from an office package credit (D1)
 * or bought online (D2, `payment_id` set; an owner listing has no office or
 * subscription).
 *
 * @property string $id
 * @property string $listing_id
 * @property string|null $organization_id
 * @property string|null $subscription_id
 * @property string|null $feature_usage_id
 * @property string|null $payment_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property CarbonImmutable|null $cancelled_at
 * @property bool $credit_returned
 */
final class ListingFeaturing extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    public function isEffective(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->cancelled_at === null && $this->ends_at->greaterThan($at);
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'credit_returned' => 'boolean',
        ];
    }
}
