<?php

namespace Modules\Subscriptions\Infrastructure\Persistence\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A sales offer on one package version for one office (FR-ADM-06), stored as
 * an approved percentage or fixed amount. The package-change quote shows it
 * and the D2 checkout deducts it from a new subscription or a renewal, never
 * from an upgrade (GAP-011 engineering default, pending approval).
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

    /**
     * The offer an office can use now on this exact package version: the one
     * expiring first, and a fixed amount only in the version's own currency.
     */
    public static function redeemableFor(string $organizationId, SubscriptionPackageVersion $version, CarbonImmutable $at): ?self
    {
        return self::query()
            ->where('organization_id', $organizationId)->where('package_version_id', $version->id)
            ->whereNull('revoked_at')->whereColumn('used_count', '<', 'max_uses')
            ->where('valid_from', '<=', $at)->where('valid_until', '>', $at)
            ->orderBy('valid_until')->get()
            ->first(fn (self $discount): bool => $discount->discount_type === self::TYPE_PERCENTAGE
                || mb_strtoupper((string) $discount->getAttribute('amount_currency')) === mb_strtoupper((string) $version->price_currency));
    }

    /** What the offer takes off this price, to 4 decimals, never more than the price. */
    public function amountOff(string $price): string
    {
        $amount = $this->discount_type === self::TYPE_PERCENTAGE
            ? bcdiv(bcmul($price, (string) $this->percentage, 6), '100', 4)
            : bcadd((string) $this->amount, '0', 4);

        return bccomp($amount, $price, 4) > 0 ? bcadd($price, '0', 4) : $amount;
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
