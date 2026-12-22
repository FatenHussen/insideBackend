<?php

namespace Modules\Subscriptions\Infrastructure\Payments;

use App\Shared\Contracts\PaymentFulfiller;
use App\Shared\Payments\VerifiedPayment;
use Illuminate\Support\Facades\DB;
use Modules\Subscriptions\Application\Services\SubscriptionLifecycle;
use Modules\Subscriptions\Domain\Exceptions\SubscriptionException;
use Modules\Subscriptions\Infrastructure\Persistence\Models\Subscription;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionSpecialDiscount;

/**
 * Applies a confirmed package payment (UC-26 step 8, A1): a new package starts
 * now, a renewal is the next period, an upgrade applies to the running one.
 * The special discount priced into the payment is redeemed once. Each payment
 * is applied once: a retry returns the subscription it already produced.
 */
final class SubscriptionPaymentFulfiller implements PaymentFulfiller
{
    public function __construct(private SubscriptionLifecycle $lifecycle) {}

    public function supports(string $purpose): bool
    {
        return in_array($purpose, [
            VerifiedPayment::PURPOSE_SUBSCRIPTION_NEW,
            VerifiedPayment::PURPOSE_SUBSCRIPTION_RENEWAL,
            VerifiedPayment::PURPOSE_SUBSCRIPTION_UPGRADE,
        ], true);
    }

    public function fulfill(VerifiedPayment $payment): array
    {
        return DB::transaction(function () use ($payment): array {
            $applied = DB::table('subscription_payment_applications')->where('payment_id', $payment->paymentId)->lockForUpdate()->first();
            if ($applied !== null) {
                return $this->outcome(Subscription::query()->findOrFail($applied->subscription_id), (string) $applied->kind);
            }

            $version = SubscriptionPackageVersion::query()->findOrFail((string) ($payment->subject['package_version_id'] ?? ''));
            $subscription = match ($payment->purpose) {
                VerifiedPayment::PURPOSE_SUBSCRIPTION_NEW => $this->lifecycle->activatePaid((string) $payment->organizationId, $version, $payment->paymentId, $payment->paidAt),
                VerifiedPayment::PURPOSE_SUBSCRIPTION_RENEWAL => $this->lifecycle->renewPaid($this->current($payment), $version, $payment->paymentId),
                default => $this->lifecycle->upgradePaid($this->current($payment), $version, $payment->paymentId),
            };

            $discountId = $payment->subject['special_discount_id'] ?? null;
            if (is_string($discountId) && $discountId !== '') {
                SubscriptionSpecialDiscount::query()->whereKey($discountId)->increment('used_count');
            }

            DB::table('subscription_payment_applications')->insert([
                'payment_id' => $payment->paymentId,
                'subscription_id' => $subscription->id,
                'kind' => $payment->purpose,
                'applied_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $this->outcome($subscription, $payment->purpose);
        });
    }

    /** @throws SubscriptionException */
    private function current(VerifiedPayment $payment): Subscription
    {
        $subscription = Subscription::query()->whereKey((string) ($payment->subject['subscription_id'] ?? ''))
            ->where('organization_id', $payment->organizationId)->first();

        return $subscription ?? throw SubscriptionException::subscriptionNotActive();
    }

    /** @return array{type: string, id: string, summary: array<string, scalar|null>} */
    private function outcome(Subscription $subscription, string $kind): array
    {
        return [
            'type' => 'subscription',
            'id' => $subscription->id,
            'summary' => [
                'kind' => $kind,
                'status' => $subscription->status,
                'package_version_id' => $subscription->package_version_id,
                'starts_at' => $subscription->starts_at?->toISOString(),
                'ends_at' => $subscription->ends_at?->toISOString(),
            ],
        ];
    }
}
