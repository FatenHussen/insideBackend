<?php

namespace App\Shared\Payments;

use Carbon\CarbonImmutable;

/**
 * A payment the gateway confirmed, as the fulfilling module needs it. The
 * purpose names what was bought; `subject` carries the identifiers fixed at
 * checkout (package version, subscription, listing, featuring days, special
 * discount; for a promotion its placement, target, days and chosen start), so
 * fulfilment applies exactly what was priced and paid.
 */
final readonly class VerifiedPayment
{
    public const PURPOSE_SUBSCRIPTION_NEW = 'subscription_new';

    public const PURPOSE_SUBSCRIPTION_RENEWAL = 'subscription_renewal';

    public const PURPOSE_SUBSCRIPTION_UPGRADE = 'subscription_upgrade';

    public const PURPOSE_LISTING_FEATURING = 'listing_featuring';

    /** FR-OFC-09 / UC-28 (D3): a promoted placement for the office page or one of its listings. */
    public const PURPOSE_PROMOTION = 'promotion';

    public const PURPOSES = [
        self::PURPOSE_SUBSCRIPTION_NEW,
        self::PURPOSE_SUBSCRIPTION_RENEWAL,
        self::PURPOSE_SUBSCRIPTION_UPGRADE,
        self::PURPOSE_LISTING_FEATURING,
        self::PURPOSE_PROMOTION,
    ];

    /**
     * @param  array{package_version_id?: string|null, subscription_id?: string|null, listing_id?: string|null, featuring_days?: int|null, special_discount_id?: string|null, placement?: string|null, target_type?: string|null, target_id?: string|null, promotion_days?: int|null, starts_at?: string|null}  $subject
     */
    public function __construct(
        public string $paymentId,
        public string $reference,
        public string $purpose,
        public string $payerUserId,
        public ?string $organizationId,
        public array $subject,
        public CarbonImmutable $paidAt,
    ) {}
}
