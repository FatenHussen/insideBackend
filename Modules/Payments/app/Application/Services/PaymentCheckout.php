<?php

namespace Modules\Payments\Application\Services;

use App\Shared\Payments\VerifiedPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Listings\Infrastructure\Persistence\Models\Listing;
use Modules\Listings\Infrastructure\Persistence\Models\ListingFeaturing;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Payments\Domain\Contracts\ManualPaymentGateway;
use Modules\Payments\Domain\Contracts\PaymentGateway;
use Modules\Payments\Domain\Exceptions\PaymentException;
use Modules\Payments\Infrastructure\Gateways\PaymentGateways;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Subscriptions\Application\Services\PromotionSchedule;
use Modules\Subscriptions\Application\Services\SubscriptionChanges;
use Modules\Subscriptions\Domain\Exceptions\PromotionException;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionSpecialDiscount;
use Throwable;

/**
 * Opens a checkout (UC-26, UC-20): prices the purchase in USD, applies the
 * office's special discount where it fits, converts the amount to the gateway
 * currency at the rate in force (BR-31), records a pending payment and asks
 * the gateway for the page the payer is sent to. Nothing is activated here;
 * only a gateway confirmation does that (FR-PAY-01 AC-1).
 *
 * Pricing decisions (GAP-011, pending business approval):
 * - new package or renewal: the package price, minus a redeemable special
 *   discount offered to this office for that exact package version;
 * - upgrade: the price difference for the remaining days as the package
 *   screen quotes it (SubscriptionChanges::quote); discounts do not apply;
 * - downgrade: never paid, it is scheduled for renewal (BR-30);
 * - featuring: the administration's USD price for the chosen duration;
 * - promotion (FR-OFC-09, D3): the administration's daily USD rate for the
 *   chosen placement and target kind, times the chosen duration.
 */
final class PaymentCheckout
{
    public function __construct(
        private PaymentGateways $gateways,
        private SubscriptionChanges $changes,
        private GatewayConversion $conversion,
        private PaymentNumbers $numbers,
        private PaymentSettings $settings,
        private PromotionSchedule $promotionSchedule,
    ) {}

    /** @throws PaymentException */
    public function forSubscription(User $payer, string $packageVersionId, string $method, ?CarbonImmutable $now = null): Payment
    {
        $now ??= CarbonImmutable::now();
        $gateway = $this->availableGateway($method);
        $organization = $this->payerOffice($payer);
        $version = $this->changes->offeredVersion($packageVersionId);
        $quote = $this->changes->quote($organization, $version, $now);

        $purpose = match ($quote['kind']) {
            SubscriptionChanges::KIND_NEW => VerifiedPayment::PURPOSE_SUBSCRIPTION_NEW,
            SubscriptionChanges::KIND_RENEWAL => VerifiedPayment::PURPOSE_SUBSCRIPTION_RENEWAL,
            SubscriptionChanges::KIND_UPGRADE => VerifiedPayment::PURPOSE_SUBSCRIPTION_UPGRADE,
            default => throw PaymentException::downgradeNotPayable(),
        };
        $current = $quote['current']['subscription_id'] ?? null;
        $this->assertSubscriptionCheckoutAllowed($organization->id, $purpose);

        $currency = (string) $version->price_currency;
        $price = $purpose === VerifiedPayment::PURPOSE_SUBSCRIPTION_UPGRADE
            ? (string) ($quote['amount']['amount'] ?? '0')
            : bcadd((string) $version->price_amount, '0', 4);
        $discount = $purpose === VerifiedPayment::PURPOSE_SUBSCRIPTION_UPGRADE ? null : $this->redeemableDiscount($organization->id, $version, $now);
        $discountAmount = $discount === null ? '0' : $this->discountAmount($discount, $price, $currency);

        $remainingDays = $purpose === VerifiedPayment::PURPOSE_SUBSCRIPTION_UPGRADE && is_int($quote['remaining_days']) ? $quote['remaining_days'] : null;
        [$descriptionAr, $descriptionEn] = self::subscriptionLine($purpose, (string) $version->name_ar, (string) $version->name_en, (int) $version->duration_days, $remainingDays);
        $subject = [
            'package_version_id' => $version->id,
            'subscription_id' => is_string($current) ? $current : null,
            'special_discount_id' => $discount?->id,
        ];
        if ($purpose === VerifiedPayment::PURPOSE_SUBSCRIPTION_UPGRADE) {
            $subject['remaining_days'] = $remainingDays;
        }

        return $this->open($gateway, $method, $payer, $organization->id, $purpose, $subject, $descriptionAr, $descriptionEn, $price, $discountAmount, $currency, $now);
    }

    /**
     * The payment line as the payment screens write it, kept on the payment
     * and copied to its receipt: «ترقية إلى نخبة (7 أيام)», «اشتراك «احترافية»
     * شهري», «تجديد «احترافية» شهري». Payments already stored keep their text.
     *
     * @return array{0: string, 1: string}
     */
    public static function subscriptionLine(string $purpose, string $nameAr, string $nameEn, int $durationDays, ?int $remainingDays): array
    {
        if ($purpose === VerifiedPayment::PURPOSE_SUBSCRIPTION_UPGRADE) {
            return $remainingDays === null
                ? ['ترقية إلى '.$nameAr, 'Upgrade to '.$nameEn]
                : ['ترقية إلى '.$nameAr.' ('.self::daysAr($remainingDays).')', 'Upgrade to '.$nameEn.' ('.self::daysEn($remainingDays).')'];
        }
        [$periodAr, $periodEn] = self::periodWords($durationDays);
        $renewal = $purpose === VerifiedPayment::PURPOSE_SUBSCRIPTION_RENEWAL;

        return [
            ($renewal ? 'تجديد' : 'اشتراك').' «'.$nameAr.'» '.$periodAr,
            $periodEn.' "'.$nameEn.'" '.($renewal ? 'renewal' : 'subscription'),
        ];
    }

    /**
     * The package period as one word where there is one (30 days = شهري);
     * any other length is written in days.
     *
     * @return array{0: string, 1: string}
     */
    private static function periodWords(int $durationDays): array
    {
        return match ($durationDays) {
            7 => ['أسبوعي', 'Weekly'],
            30 => ['شهري', 'Monthly'],
            90 => ['ربع سنوي', 'Quarterly'],
            180 => ['نصف سنوي', 'Half-yearly'],
            365 => ['سنوي', 'Yearly'],
            default => ['لمدة '.self::daysAr($durationDays), $durationDays.'-day'],
        };
    }

    /** Arabic day count: يوم واحد، يومان، 3–10 أيام، 11 يوماً فأكثر. */
    public static function daysAr(int $days): string
    {
        return match (true) {
            $days === 1 => 'يوم واحد',
            $days === 2 => 'يومان',
            $days >= 3 && $days <= 10 => $days.' أيام',
            default => $days.' يوماً',
        };
    }

    public static function daysEn(int $days): string
    {
        return $days === 1 ? '1 day' : $days.' days';
    }

    /** @throws PaymentException */
    public function forFeaturing(User $payer, string $listingId, int $days, string $method, ?CarbonImmutable $now = null): Payment
    {
        $now ??= CarbonImmutable::now();
        $gateway = $this->availableGateway($method);
        $listing = $this->payerListing($payer, $listingId);
        if (! $listing->isPubliclyVisible($now)) {
            throw PaymentException::listingNotFeaturable();
        }
        $featured = ListingFeaturing::query()->where('listing_id', $listing->id)->whereNull('cancelled_at')->where('ends_at', '>', $now)->exists();
        if ($featured) {
            throw PaymentException::listingAlreadyFeatured();
        }
        $option = collect($this->settings->featuringOptions())->firstWhere('days', $days) ?? throw PaymentException::featuringOptionUnknown($days);

        return $this->open($gateway, $method, $payer, $listing->organization_id, VerifiedPayment::PURPOSE_LISTING_FEATURING, [
            'listing_id' => $listing->id,
            'featuring_days' => $days,
        ], 'تمييز العقار '.$listing->reference.' لمدة '.$days.' يوماً', 'Featuring of listing '.$listing->reference.' for '.$days.' days',
            bcadd($option['price_usd'], '0', 4), '0', 'USD', $now);
    }

    /**
     * UC-28 steps 1–2: the price and the dates the chosen promotion can run.
     * When the requested start does not fit, `starts_at` is the nearest one
     * that does (ر1), or null when nothing fits within a year.
     *
     * `price_per_day_usd` is the administration's daily rate and `total`
     * (also given as `price`) is rate × days: «6 USD × 14 يوماً = 84 USD».
     *
     * @return array{placement: string, target_type: string, target_id: string, days: int, price_per_day_usd: string, total: array{amount: string, currency: string}, price: array{amount: string, currency: string}, gateway_amount: array{amount: string, currency: string, rate: string}|null, requested_starts_at: string, available: bool, starts_at: string|null, ends_at: string|null}
     *
     * @throws PromotionException
     */
    public function promotionQuote(User $payer, string $placement, string $targetType, ?string $targetId, int $days, ?CarbonImmutable $startsAt = null, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $target = $this->promotionTarget($payer, $targetType, $targetId, $now);
        $option = $this->promotionOption($placement, $targetType, $days);
        $requested = $startsAt !== null && $startsAt->greaterThan($now) ? $startsAt : $now;
        $capacity = $this->settings->promotionCapacity()[$placement] ?? null;
        $earliest = $this->promotionSchedule->earliestStart($placement, $targetType, $target['id'], $requested, $days, $capacity);

        return [
            'placement' => $placement,
            'target_type' => $targetType,
            'target_id' => $target['id'],
            'days' => $days,
            'price_per_day_usd' => $option['price_per_day_usd'],
            'total' => ['amount' => $option['price_usd'], 'currency' => 'USD'],
            'price' => ['amount' => $option['price_usd'], 'currency' => 'USD'],
            'gateway_amount' => $this->gatewayAmount($option['price_usd'], $now),
            'requested_starts_at' => $requested->toISOString(),
            'available' => $earliest !== null && $earliest->equalTo($requested),
            'starts_at' => $earliest?->toISOString(),
            'ends_at' => $earliest?->addDays($days)->toISOString(),
        ];
    }

    /**
     * UC-28 step 3: pay for a promoted placement of the office page or one of
     * its public listings. Without a start it runs from the gateway's
     * confirmation; a start that does not fit is refused with the nearest
     * free one (ر1).
     *
     * @throws PaymentException
     * @throws PromotionException
     */
    public function forPromotion(User $payer, string $placement, string $targetType, ?string $targetId, int $days, ?CarbonImmutable $startsAt, string $method, ?CarbonImmutable $now = null): Payment
    {
        $now ??= CarbonImmutable::now();
        $gateway = $this->availableGateway($method);
        $target = $this->promotionTarget($payer, $targetType, $targetId, $now);
        $option = $this->promotionOption($placement, $targetType, $days);
        $requested = $startsAt !== null && $startsAt->greaterThan($now) ? $startsAt : null;
        $capacity = $this->settings->promotionCapacity()[$placement] ?? null;
        if (! $this->promotionSchedule->fits($placement, $targetType, $target['id'], $requested ?? $now, $days, $capacity)) {
            $earliest = $this->promotionSchedule->earliestStart($placement, $targetType, $target['id'], $requested ?? $now, $days, $capacity);
            throw PromotionException::slotUnavailable($earliest?->toISOString());
        }

        [$placeAr, $placeEn] = $placement === 'home' ? ['الرئيسية', 'the home page'] : ['أعلى البحث', 'the top of search'];

        return $this->open($gateway, $method, $payer, $target['organization_id'], VerifiedPayment::PURPOSE_PROMOTION, [
            'placement' => $placement,
            'target_type' => $targetType,
            'target_id' => $target['id'],
            'promotion_days' => $days,
            'price_per_day_usd' => $option['price_per_day_usd'],
            'starts_at' => $requested?->toISOString(),
        ], 'ظهور مروّج في '.$placeAr.' لـ'.$target['label_ar'].' لمدة '.self::daysAr($days),
            'Promoted placement on '.$placeEn.' for '.$target['label_en'].' for '.self::daysEn($days),
            bcadd($option['price_usd'], '0', 4), '0', 'USD', $now);
    }

    /**
     * UC-28 step 1: each placement, target and duration with its daily rate
     * and the total for that duration (`price` repeats `total`).
     *
     * @return list<array{placement: string, target_type: string, days: int, price_per_day_usd: string, total: array{amount: string, currency: string}, price: array{amount: string, currency: string}, gateway_amount: array{amount: string, currency: string, rate: string}|null}>
     */
    public function promotionOptions(?CarbonImmutable $now = null): array
    {
        return array_map(fn (array $option): array => [
            'placement' => $option['placement'],
            'target_type' => $option['target_type'],
            'days' => $option['days'],
            'price_per_day_usd' => $option['price_per_day_usd'],
            'total' => ['amount' => $option['price_usd'], 'currency' => 'USD'],
            'price' => ['amount' => $option['price_usd'], 'currency' => 'USD'],
            'gateway_amount' => $this->gatewayAmount($option['price_usd'], $now),
        ], $this->settings->promotionOptions());
    }

    /** @return list<array{days: int, price: array{amount: string, currency: string}, gateway_amount: array{amount: string, currency: string, rate: string}|null}> */
    public function featuringOptions(?CarbonImmutable $now = null): array
    {
        return array_map(function (array $option) use ($now): array {
            try {
                $converted = $this->conversion->convert($option['price_usd'], 'USD', $now);
                $gateway = ['amount' => $converted['amount'], 'currency' => $converted['currency'], 'rate' => $converted['rate']];
            } catch (PaymentException) {
                $gateway = null;
            }

            return ['days' => $option['days'], 'price' => ['amount' => $option['price_usd'], 'currency' => 'USD'], 'gateway_amount' => $gateway];
        }, $this->settings->featuringOptions());
    }

    /** @return array{amount: string, currency: string, rate: string}|null */
    private function gatewayAmount(string $priceUsd, ?CarbonImmutable $now): ?array
    {
        try {
            $converted = $this->conversion->convert($priceUsd, 'USD', $now);

            return ['amount' => $converted['amount'], 'currency' => $converted['currency'], 'rate' => $converted['rate']];
        } catch (PaymentException) {
            return null;
        }
    }

    /**
     * UC-28 precondition: a verified, active office with a live package. The
     * target is the office page itself or one of the office's listings that
     * the public can see.
     *
     * @return array{organization_id: string, id: string, label_ar: string, label_en: string}
     *
     * @throws PaymentException
     * @throws PromotionException
     */
    private function promotionTarget(User $payer, string $targetType, ?string $targetId, CarbonImmutable $now): array
    {
        $organization = $this->payerOffice($payer);
        $live = Subscription::query()->where('organization_id', $organization->id)->where('status', Subscription::STATUS_ACTIVE)->get()
            ->contains(fn (Subscription $subscription): bool => $subscription->grantsEntitlement($now));
        if (! $live) {
            throw PromotionException::subscriptionRequired();
        }

        if ($targetType === SubscriptionPromotion::TARGET_ORGANIZATION) {
            abort_if($targetId !== null && $targetId !== $organization->id, 404);

            return ['organization_id' => $organization->id, 'id' => $organization->id,
                'label_ar' => 'المكتب '.$organization->commercial_name, 'label_en' => 'office '.$organization->commercial_name];
        }

        $listing = $targetId === null ? null : Listing::query()->whereKey($targetId)->first();
        abort_unless($listing instanceof Listing && $listing->isOfficeListing() && $listing->organization_id === $organization->id, 404);
        if (! $listing->isPubliclyVisible($now)) {
            throw PromotionException::targetNotPromotable();
        }

        return ['organization_id' => $organization->id, 'id' => $listing->id,
            'label_ar' => 'العقار '.$listing->reference, 'label_en' => 'listing '.$listing->reference];
    }

    /**
     * @return array{placement: string, target_type: string, days: int, price_per_day_usd: string, price_usd: string}
     *
     * @throws PromotionException
     */
    private function promotionOption(string $placement, string $targetType, int $days): array
    {
        foreach ($this->settings->promotionOptions() as $option) {
            if ($option['placement'] === $placement && $option['target_type'] === $targetType && $option['days'] === $days) {
                return $option;
            }
        }

        throw PromotionException::optionUnknown($placement, $targetType, $days);
    }

    /**
     * @param  array<string, string|int|null>  $subject
     *
     * @throws PaymentException
     */
    private function open(PaymentGateway $gateway, string $method, User $payer, ?string $organizationId, string $purpose, array $subject, string $descriptionAr, string $descriptionEn, string $price, string $discount, string $currency, CarbonImmutable $now): Payment
    {
        $amount = bcsub($price, $discount, 4);
        if (bccomp($amount, '0', 4) <= 0) {
            throw PaymentException::nothingToPay();
        }
        $this->assertNoPendingTwin($payer->id, $purpose, $subject, $now);
        $converted = $this->conversion->convert($amount, $currency, $now);
        $manual = $gateway instanceof ManualPaymentGateway;
        $window = $manual ? $gateway->proofWindowMinutes() : (int) config('payments.checkout_expiry_minutes', 30);

        $payment = DB::transaction(function () use ($payer, $organizationId, $purpose, $subject, $descriptionAr, $descriptionEn, $price, $discount, $amount, $currency, $converted, $method, $manual, $window, $now): Payment {
            $payment = new Payment;
            $payment->forceFill([
                'reference' => $this->numbers->paymentReference($now),
                'payer_user_id' => $payer->id,
                'organization_id' => $organizationId,
                'purpose' => $purpose,
                'subject' => $subject,
                'description_ar' => mb_substr($descriptionAr, 0, 255),
                'description_en' => mb_substr($descriptionEn, 0, 255),
                'price_usd' => $price,
                'discount_usd' => $discount,
                'amount_usd' => $amount,
                'price_currency' => mb_strtoupper($currency),
                'exchange_rate' => $converted['rate'],
                'rate_effective_at' => $converted['rate_effective_at'],
                'amount_gateway' => $converted['amount'],
                'gateway_currency' => $converted['currency'],
                'method' => $method,
                'collection' => $manual ? Payment::COLLECTION_MANUAL_TRANSFER : Payment::COLLECTION_GATEWAY,
                'status' => Payment::STATUS_PENDING,
                'expires_at' => $now->addMinutes($window),
            ])->save();

            return $payment;
        });

        try {
            $checkout = $gateway->createCheckout($payment, config('payments.return_url'));
        } catch (Throwable $exception) {
            $payment->forceFill(['status' => Payment::STATUS_FAILED, 'failed_at' => $now, 'failure_reason' => 'checkout_not_opened'])->save();
            throw $exception;
        }

        $expiresAt = $checkout->expiresAt !== null && $checkout->expiresAt->lessThan($payment->expires_at) ? $checkout->expiresAt : $payment->expires_at;
        $payment->forceFill([
            'gateway_reference' => $checkout->gatewayReference,
            'checkout_url' => $checkout->checkoutUrl,
            'expires_at' => $expiresAt,
        ])->save();

        return $payment;
    }

    /** @throws PaymentException */
    private function availableGateway(string $method): PaymentGateway
    {
        $gateway = $this->gateways->enabled($method);
        if (! $gateway->isAvailable()) {
            throw PaymentException::gatewayUnavailable($method);
        }

        return $gateway;
    }

    /** UC-26 precondition: an activated office account owned by the payer. */
    private function payerOffice(User $payer): Organization
    {
        $organization = Organization::query()->where('owner_user_id', $payer->id)->first();
        if (! $organization instanceof Organization || $organization->account_status !== 'active' || $organization->verification_status !== 'verified') {
            throw PaymentException::organizationRequired();
        }

        return $organization;
    }

    /** An owner pays for their own listing; an office owner for the office's listings. */
    private function payerListing(User $payer, string $listingId): Listing
    {
        $listing = Listing::query()->whereKey($listingId)->first();
        $owns = $listing instanceof Listing && ($listing->isOfficeListing()
            ? Organization::query()->whereKey($listing->organization_id)->where('owner_user_id', $payer->id)->exists()
            : $listing->owner_user_id === $payer->id);
        abort_unless($owns, 404);

        return $listing;
    }

    /**
     * A new package needs an office without a scheduled or active package; a
     * renewal is paid once per coming period.
     *
     * @throws PaymentException
     */
    private function assertSubscriptionCheckoutAllowed(string $organizationId, string $purpose): void
    {
        $scheduled = Subscription::query()->where('organization_id', $organizationId)->where('status', Subscription::STATUS_SCHEDULED)->exists();
        if ($purpose === VerifiedPayment::PURPOSE_SUBSCRIPTION_NEW && ($scheduled || Subscription::query()->where('organization_id', $organizationId)->where('status', Subscription::STATUS_ACTIVE)->exists())) {
            throw PaymentException::subscriptionExistsForNewCheckout();
        }
        if ($purpose === VerifiedPayment::PURPOSE_SUBSCRIPTION_RENEWAL && $scheduled) {
            throw PaymentException::renewalAlreadyScheduled();
        }
    }

    /**
     * One live checkout per purchase: a second tap while the first checkout is
     * still open, or while its transfer receipt waits for review, points the
     * payer back to it instead of charging twice.
     *
     * @param  array<string, string|int|null>  $subject
     *
     * @throws PaymentException
     */
    private function assertNoPendingTwin(string $payerId, string $purpose, array $subject, CarbonImmutable $now): void
    {
        $key = self::twinKey($subject);
        $twin = Payment::query()->where('payer_user_id', $payerId)->where('purpose', $purpose)
            ->where(fn ($open) => $open->where(fn ($pending) => $pending->where('status', Payment::STATUS_PENDING)->where('expires_at', '>', $now))
                ->orWhere('status', Payment::STATUS_UNDER_REVIEW))->get()
            ->first(fn (Payment $payment): bool => self::twinKey($payment->subject) === $key);
        if ($twin instanceof Payment) {
            throw PaymentException::checkoutPending($twin->id);
        }
    }

    /**
     * What makes two checkouts the same purchase: the listing, the package
     * version, or for a promotion its placement and target.
     *
     * @param  array<string, mixed>  $subject
     */
    private static function twinKey(array $subject): ?string
    {
        $key = $subject['listing_id'] ?? $subject['package_version_id'] ?? null;
        if ($key === null && isset($subject['placement'], $subject['target_id'])) {
            $key = $subject['placement'].':'.$subject['target_id'];
        }

        return is_string($key) ? $key : null;
    }

    private function redeemableDiscount(string $organizationId, SubscriptionPackageVersion $version, CarbonImmutable $now): ?SubscriptionSpecialDiscount
    {
        return SubscriptionSpecialDiscount::query()
            ->where('organization_id', $organizationId)->where('package_version_id', $version->id)
            ->whereNull('revoked_at')->whereColumn('used_count', '<', 'max_uses')
            ->where('valid_from', '<=', $now)->where('valid_until', '>', $now)
            ->orderBy('valid_until')->get()
            ->first(fn (SubscriptionSpecialDiscount $discount): bool => $discount->discount_type === SubscriptionSpecialDiscount::TYPE_PERCENTAGE
                || mb_strtoupper((string) $discount->getAttribute('amount_currency')) === mb_strtoupper((string) $version->price_currency));
    }

    /** The discount in the price currency, never more than the price. */
    private function discountAmount(SubscriptionSpecialDiscount $discount, string $price, string $currency): string
    {
        $amount = $discount->discount_type === SubscriptionSpecialDiscount::TYPE_PERCENTAGE
            ? bcdiv(bcmul($price, (string) $discount->percentage, 6), '100', 4)
            : bcadd((string) $discount->amount, '0', 4);

        return bccomp($amount, $price, 4) > 0 ? $price : $amount;
    }
}
