<?php

namespace Modules\Subscriptions\Infrastructure\Payments;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\PaymentFulfiller;
use App\Shared\Payments\VerifiedPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Organizations\Infrastructure\Persistence\Models\Organization;
use Modules\Subscriptions\Application\Services\PromotionSchedule;
use Modules\Subscriptions\Domain\Exceptions\PromotionException;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPromotion;

/**
 * FR-OFC-09 / UC-28 step 4 (D3): a promoted placement starts once the gateway
 * confirmed its payment, for the placement, target and days that were priced.
 * It starts on the chosen date, or now if that date has passed. Should the
 * target meanwhile hold another promotion in the placement, the paid window
 * follows it, so the payer never loses paid days. Each payment promotes once.
 */
final class PromotionPaymentFulfiller implements PaymentFulfiller
{
    public function __construct(private PromotionSchedule $schedule, private AuditRecorder $audit) {}

    public function supports(string $purpose): bool
    {
        return $purpose === VerifiedPayment::PURPOSE_PROMOTION;
    }

    public function fulfill(VerifiedPayment $payment): array
    {
        return DB::transaction(function () use ($payment): array {
            $existing = SubscriptionPromotion::query()->where('payment_id', $payment->paymentId)->first();
            if ($existing instanceof SubscriptionPromotion) {
                return $this->outcome($existing);
            }

            $organization = Organization::query()->whereKey((string) $payment->organizationId)->lockForUpdate()->first();
            if (! $organization instanceof Organization || $organization->account_status !== 'active' || $organization->verification_status !== 'verified') {
                throw PromotionException::targetNotPromotable();
            }

            $placement = (string) ($payment->subject['placement'] ?? '');
            $targetType = (string) ($payment->subject['target_type'] ?? '');
            $targetId = (string) ($payment->subject['target_id'] ?? '');
            $days = max(1, (int) ($payment->subject['promotion_days'] ?? 0));
            if (! in_array($placement, SubscriptionPromotion::PLACEMENTS, true) || ! in_array($targetType, SubscriptionPromotion::TARGETS, true) || $targetId === '') {
                throw PromotionException::targetNotPromotable();
            }

            $now = CarbonImmutable::now();
            $chosen = isset($payment->subject['starts_at']) ? CarbonImmutable::parse((string) $payment->subject['starts_at']) : $now;
            $startsAt = $chosen->greaterThan($now) ? $chosen : $now;
            $startsAt = $this->schedule->earliestStart($placement, $targetType, $targetId, $startsAt, $days, null) ?? $startsAt;

            $promotion = new SubscriptionPromotion;
            $promotion->forceFill([
                'target_type' => $targetType,
                'target_id' => $targetId,
                'placement' => $placement,
                'source' => SubscriptionPromotion::SOURCE_PAID,
                'payment_id' => $payment->paymentId,
                'purchased_by_user_id' => $payment->payerUserId,
                'reason' => 'Paid promotion '.$payment->reference,
                'starts_at' => $startsAt,
                'ends_at' => $startsAt->addDays($days),
                'created_by' => null,
            ])->save();
            $this->audit->record('promotion.activated_by_payment', null, 'promotion', $promotion->id, [
                'payment_id' => $payment->paymentId, 'organization_id' => $organization->id,
                'target_type' => $targetType, 'target_id' => $targetId, 'placement' => $placement, 'days' => $days,
            ]);

            return $this->outcome($promotion);
        });
    }

    /** @return array{type: string, id: string, summary: array<string, scalar|null>} */
    private function outcome(SubscriptionPromotion $promotion): array
    {
        return [
            'type' => 'promotion',
            'id' => $promotion->id,
            'summary' => [
                'placement' => $promotion->placement,
                'target_type' => $promotion->target_type,
                'target_id' => $promotion->target_id,
                'starts_at' => $promotion->starts_at->toISOString(),
                'ends_at' => $promotion->ends_at->toISOString(),
            ],
        ];
    }
}
