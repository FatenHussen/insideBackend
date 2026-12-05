<?php

namespace Modules\Listings\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * FR-LST-09 D1: a featuring window paid from an office package credit.
 *
 * @property string $id
 * @property string $listing_id
 * @property string $organization_id
 * @property string $subscription_id
 * @property string|null $feature_usage_id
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
