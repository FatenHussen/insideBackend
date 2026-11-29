<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A sales offer on one package version for one office (FR-ADM-06). The discount
 * is stored as an approved percentage or fixed amount; applying it to a charge
 * is D2 billing work and is deliberately not computed here (GAP-011).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $package_version_id
 * @property string $discount_type
 * @property string|null $percentage
 * @property string|null $amount
 * @property int $max_uses
 * @property int $used_count
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable $valid_until
 * @property CarbonImmutable|null $revoked_at
 */
final class SubscriptionSpecialDiscount extends Model
{
    use HasUuids;

    public const TYPE_PERCENTAGE = 'percentage';

    public const TYPE_FIXED_AMOUNT = 'fixed_amount';

    protected $guarded = ['id', 'used_count', 'revoked_at', 'created_by'];

    public function isRedeemable(?CarbonImmutable $at = null): bool
    {
        $at ??= CarbonImmutable::now();

        return $this->revoked_at === null
            && $this->used_count < $this->max_uses
            && $at->greaterThanOrEqualTo($this->valid_from)
            && $at->lessThan($this->valid_until);
    }

    protected function casts(): array
    {
        return [
            'percentage' => 'decimal:2',
            'amount' => 'decimal:4',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'valid_from' => 'immutable_datetime',
            'valid_until' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
        ];
    }
}
