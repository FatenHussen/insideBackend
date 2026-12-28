<?php

namespace Modules\Payments\Application\Services;

use App\Shared\Contracts\AnalyticsRecorder;
use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\BusinessRuleViolation;
use App\Shared\Contracts\NotificationDispatcher;
use App\Shared\Contracts\PaymentFulfiller;
use App\Shared\Payments\VerifiedPayment;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Payments\Domain\Exceptions\PaymentException;
use Modules\Payments\Domain\GatewayReport;
use Modules\Payments\Infrastructure\Gateways\PaymentGateways;
use Modules\Payments\Infrastructure\Persistence\Models\AccountTransaction;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use Modules\Payments\Infrastructure\Persistence\Models\PaymentGatewayEvent;
use Modules\Payments\Infrastructure\Persistence\Models\PaymentReceipt;
use Modules\Subscriptions\Infrastructure\Persistence\Models\SubscriptionPackageVersion;
use Throwable;

/**
 * Applies what a gateway reports (FR-PAY-01 AC-1/AC-2, UC-26 ر1/ر2):
 * - every notification is logged once; a repeated one is flagged and changes nothing;
 * - success moves the payment to `succeeded` once, issues its receipt and the
 *   account transaction in the same transaction, then hands the purchase to
 *   the module that owns it;
 * - failure or cancellation of a pending payment changes nothing else;
 * - a success reported after the checkout expired, failed or was cancelled is
 *   still honoured (the payer was charged) and flagged for reconciliation.
 */
final class PaymentSettlement
{
    public function __construct(
        private PaymentGateways $gateways,
        private PaymentNumbers $numbers,
        private NotificationDispatcher $notifications,
        private AnalyticsRecorder $analytics,
        private AuditRecorder $audit,
    ) {}

    /**
     * @return array{outcome: string, payment_id: string|null}
     *
     * @throws PaymentException when the callback cannot be authenticated
     */
    public function handleCallback(string $method, Request $request): array
    {
        if (! in_array($method, $this->gateways->methods(), true)) {
            throw PaymentException::invalidCallback();
        }
        $report = $this->gateways->for($method)->parseCallback($request);
        $payment = Payment::query()->where('method', $method)->where('gateway_reference', $report->gatewayReference)->first();

        $event = $this->log($method, PaymentGatewayEvent::SOURCE_CALLBACK, $report, $payment);
        if ($event->duplicate) {
            return ['outcome' => 'duplicate', 'payment_id' => $payment?->id];
        }
        if (! $payment instanceof Payment) {
            $event->forceFill(['outcome' => 'unknown_payment'])->save();
            Log::warning('Payment callback for an unknown checkout', ['method' => $method, 'gateway_reference' => $report->gatewayReference]);

            return ['outcome' => 'unknown_payment', 'payment_id' => null];
        }

        $outcome = $this->apply($payment, $report);
        $event->forceFill(['outcome' => $outcome])->save();

        return ['outcome' => $outcome, 'payment_id' => $payment->id];
    }

    /**
     * UC-49 A1: ask the gateway for a payment's status and apply it.
     *
     * @throws PaymentException
     */
    public function reconcile(Payment $payment): Payment
    {
        if ($payment->isManualTransfer()) {
            throw PaymentException::reviewedManually();
        }
        $gateway = $this->gateways->for($payment->method);
        if (! $gateway->isAvailable()) {
            throw PaymentException::gatewayUnavailable($payment->method);
        }

        $report = $gateway->fetchStatus($payment);
        $event = $this->log($payment->method, PaymentGatewayEvent::SOURCE_STATUS_QUERY, $report, $payment);
        $outcome = $event->duplicate ? 'unchanged' : $this->apply($payment, $report);
        $event->forceFill(['outcome' => $event->duplicate ? 'duplicate' : $outcome])->save();
        $payment->forceFill(['last_gateway_check_at' => CarbonImmutable::now()])->save();

        return $payment->refresh();
    }

    /**
     * Close checkouts that were never confirmed in time (UC-20 ر2). Where the
     * gateway can be asked, its answer wins; otherwise the checkout expires.
     * A manual transfer expires when its receipt was not uploaded in time; a
     * receipt under review never expires.
     */
    public function expireOverdue(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $expired = 0;

        Payment::query()->where('status', Payment::STATUS_PENDING)->where('expires_at', '<=', $now)->orderBy('expires_at')
            ->each(function (Payment $payment) use ($now, &$expired): void {
                if (! $payment->isManualTransfer() && $this->gateways->for($payment->method)->isAvailable()) {
                    try {
                        $payment = $this->reconcile($payment);
                    } catch (Throwable $exception) {
                        Log::warning('Payment status query failed before expiry', ['payment_id' => $payment->id, 'error' => $exception->getMessage()]);
                    }
                }
                $changed = DB::transaction(function () use ($payment, $now): bool {
                    $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                    if (! $locked->isPending()) {
                        return false;
                    }
                    $locked->forceFill(['status' => Payment::STATUS_EXPIRED, 'failed_at' => $now, 'failure_reason' => 'not_confirmed_in_time'])->save();

                    return true;
                });
                if ($changed) {
                    $expired++;
                }
            });

        return $expired;
    }

    /** The payer backs out of a checkout that is still open. */
    public function cancelByPayer(Payment $payment, ?CarbonImmutable $now = null): Payment
    {
        $now ??= CarbonImmutable::now();

        return DB::transaction(function () use ($payment, $now): Payment {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw PaymentException::notPending();
            }
            $locked->forceFill(['status' => Payment::STATUS_CANCELLED, 'failed_at' => $now, 'failure_reason' => 'cancelled_by_payer'])->save();

            return $locked;
        });
    }

    /**
     * Retry applying the purchase of a succeeded payment whose fulfilment
     * failed, after the cause was fixed. Fulfillers are idempotent.
     *
     * @throws PaymentException
     */
    public function retryFulfilment(Payment $payment, Authenticatable $staff): Payment
    {
        if ($payment->status !== Payment::STATUS_SUCCEEDED || $payment->fulfilled_at !== null) {
            throw PaymentException::notFulfillable();
        }
        $this->fulfil($payment);
        $this->audit->record('payment.fulfilment_retried', $staff, 'payment', $payment->id, ['fulfilled' => $payment->refresh()->fulfilled_at !== null]);

        return $payment->refresh();
    }

    /**
     * Staff confirm a manual transfer after finding the money in the
     * administration's account (the payer's receipt is a hint, the account is
     * the proof). It then follows the gateway path: receipt, account
     * transaction, the purchase applied, the payer told. An amount other than
     * the one asked for, or a payment that had already closed, is flagged for
     * reconciliation. The provider's transfer number, when staff record it,
     * becomes the payment's gateway reference and can back one payment only.
     *
     * @throws PaymentException
     */
    public function approveTransfer(Payment $payment, StaffUser $staff, ?string $amountReceived, ?string $transactionReference, ?string $note): Payment
    {
        if (! $payment->isManualTransfer()) {
            throw PaymentException::notManualTransfer();
        }
        if ($payment->status === Payment::STATUS_SUCCEEDED) {
            throw PaymentException::notReviewable();
        }
        $transactionReference = $transactionReference === null || trim($transactionReference) === '' ? null : trim($transactionReference);
        $referenceTaken = $transactionReference !== null && Payment::query()->where('method', $payment->method)->whereKeyNot($payment->id)
            ->where('gateway_reference', $transactionReference)->exists();
        if ($referenceTaken) {
            throw PaymentException::proofAlreadyUsed();
        }

        $now = CarbonImmutable::now();
        $amount = $amountReceived === null ? (string) $payment->amount_gateway : bcadd($amountReceived, '0', 2);
        $report = new GatewayReport((string) $payment->gateway_reference, GatewayReport::SUCCEEDED, $amount, $payment->gateway_currency, [
            'decision' => Payment::REVIEW_APPROVED,
            'staff_id' => $staff->id,
            'amount_received' => $amount,
            'transaction_reference' => $transactionReference,
            'reviewed_at' => $now->toISOString(),
        ]);
        $event = $this->log($payment->method, PaymentGatewayEvent::SOURCE_MANUAL_REVIEW, $report, $payment);

        try {
            $outcome = $this->apply($payment, $report, [
                'gateway_reference' => $transactionReference ?? $payment->gateway_reference,
                'review_decision' => Payment::REVIEW_APPROVED,
                'reviewed_by' => $staff->id,
                'reviewed_at' => $now,
                'review_note' => $note === null ? null : mb_substr($note, 0, 500),
            ]);
        } catch (UniqueConstraintViolationException) {
            $event->forceFill(['outcome' => 'unchanged'])->save();
            throw PaymentException::proofAlreadyUsed();
        }
        $event->forceFill(['outcome' => $outcome])->save();
        if ($outcome === 'already_succeeded') {
            throw PaymentException::notReviewable();
        }

        $payment->refresh();
        $this->audit->record('payment.transfer_approved', $staff, 'payment', $payment->id, [
            'reference' => $payment->reference,
            'amount_received' => $amount,
            'currency' => $payment->gateway_currency,
            'transaction_reference' => $transactionReference,
            'reconciliation_status' => $payment->reconciliation_status,
            'note' => $payment->review_note,
        ]);

        return $payment;
    }

    /**
     * Staff found no matching transfer: the payment fails with the reason the
     * payer reads. The receipt stays on file. The payer may start a new
     * payment; nothing was activated.
     *
     * @throws PaymentException
     */
    public function rejectTransfer(Payment $payment, StaffUser $staff, string $reason): Payment
    {
        if (! $payment->isManualTransfer()) {
            throw PaymentException::notManualTransfer();
        }
        $now = CarbonImmutable::now();

        $rejected = DB::transaction(function () use ($payment, $staff, $reason, $now): Payment {
            $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== Payment::STATUS_UNDER_REVIEW) {
                throw PaymentException::notReviewable();
            }
            $locked->forceFill([
                'status' => Payment::STATUS_FAILED,
                'failed_at' => $now,
                'failure_reason' => 'transfer_not_confirmed',
                'review_decision' => Payment::REVIEW_REJECTED,
                'reviewed_by' => $staff->id,
                'reviewed_at' => $now,
                'review_note' => mb_substr($reason, 0, 500),
            ])->save();

            return $locked;
        });

        $this->notifications->toCustomer($rejected->payer_user_id, 'payment.transfer_rejected', [
            'payment_id' => $rejected->id, 'reference' => $rejected->reference, 'purpose' => $rejected->purpose, 'reason' => $rejected->review_note,
        ], 'payment.transfer_rejected:'.$rejected->id);
        $this->audit->record('payment.transfer_rejected', $staff, 'payment', $rejected->id, [
            'reference' => $rejected->reference, 'reason' => $rejected->review_note,
        ]);

        return $rejected;
    }

    /** @param array<string, mixed> $onSuccess further columns written in the same locked update as the success */
    private function apply(Payment $payment, GatewayReport $report, array $onSuccess = []): string
    {
        $now = CarbonImmutable::now();

        if ($report->status === GatewayReport::SUCCEEDED) {
            $outcome = DB::transaction(function () use ($payment, $report, $onSuccess, $now): string {
                $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($locked->status === Payment::STATUS_SUCCEEDED) {
                    return 'already_succeeded';
                }
                $late = ! $locked->isOpen();
                $matches = $report->amount !== null && $report->currency !== null
                    && bccomp($report->amount, (string) $locked->amount_gateway, 2) === 0
                    && mb_strtoupper($report->currency) === $locked->gateway_currency;

                $locked->forceFill([
                    'status' => Payment::STATUS_SUCCEEDED,
                    'paid_at' => $now,
                    'failed_at' => null,
                    'failure_reason' => null,
                    'gateway_amount_received' => $report->amount,
                    'reconciliation_status' => $matches && ! $late ? Payment::RECONCILIATION_MATCHED : Payment::RECONCILIATION_MISMATCH,
                    'reconciled_at' => $now,
                ] + $onSuccess)->save();
                $this->issueReceipt($locked, $now);

                return $late ? 'late_success' : 'succeeded';
            });

            if (in_array($outcome, ['succeeded', 'late_success'], true)) {
                $payment->refresh();
                $this->fulfil($payment);
                $this->announceSuccess($payment);
            }

            return $outcome;
        }

        if (in_array($report->status, [GatewayReport::FAILED, GatewayReport::CANCELLED], true)) {
            $changed = DB::transaction(function () use ($payment, $report, $now): bool {
                $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if (! $locked->isPending()) {
                    return false;
                }
                $locked->forceFill([
                    'status' => $report->status === GatewayReport::FAILED ? Payment::STATUS_FAILED : Payment::STATUS_CANCELLED,
                    'failed_at' => $now,
                    'failure_reason' => mb_substr($report->failureReason ?? $report->status, 0, 255),
                ])->save();

                return true;
            });
            if ($changed) {
                $payment->refresh();
                $this->notifications->toCustomer($payment->payer_user_id, 'payment.failed', [
                    'payment_id' => $payment->id, 'reference' => $payment->reference, 'purpose' => $payment->purpose,
                ], 'payment.failed:'.$payment->id);
            }

            return $changed ? $report->status : 'unchanged';
        }

        return 'pending';
    }

    /** FR-PAY-04 AC-1: one receipt per successful payment, plus the account transaction (FR-ADM-13). */
    private function issueReceipt(Payment $payment, CarbonImmutable $now): void
    {
        if (PaymentReceipt::query()->where('payment_id', $payment->id)->exists()) {
            return;
        }
        $collected = $payment->gateway_amount_received ?? $payment->amount_gateway;

        PaymentReceipt::query()->create([
            'payment_id' => $payment->id,
            'number' => $this->numbers->receiptNumber($now),
            'issued_at' => $now,
            'item_ar' => $payment->description_ar,
            'item_en' => $payment->description_en,
            'price_usd' => $payment->price_usd,
            'discount_usd' => $payment->discount_usd,
            'amount_usd' => $payment->amount_usd,
            'exchange_rate' => $payment->exchange_rate,
            'amount_collected' => $collected,
            'collected_currency' => $payment->gateway_currency,
            'method' => $payment->method,
            'gateway_reference' => $payment->gateway_reference,
        ]);
        AccountTransaction::query()->create([
            'payer_user_id' => $payment->payer_user_id,
            'organization_id' => $payment->organization_id,
            'payment_id' => $payment->id,
            'type' => AccountTransaction::TYPE_PAYMENT,
            'description_ar' => $payment->description_ar,
            'description_en' => $payment->description_en,
            'amount_usd' => $payment->amount_usd,
            'amount_collected' => $collected,
            'collected_currency' => $payment->gateway_currency,
            'occurred_at' => $now,
        ]);
    }

    /**
     * Hands the purchase to the module that owns it. A failure leaves the
     * payment succeeded with the reason recorded, so the team can fix the
     * cause and retry (the payer was charged; nothing is lost).
     */
    private function fulfil(Payment $payment): void
    {
        $verified = new VerifiedPayment(
            paymentId: $payment->id,
            reference: $payment->reference,
            purpose: $payment->purpose,
            payerUserId: $payment->payer_user_id,
            organizationId: $payment->organization_id,
            subject: $payment->subject,
            paidAt: $payment->paid_at ?? CarbonImmutable::now(),
        );

        /** @var iterable<PaymentFulfiller> $fulfillers */
        $fulfillers = app()->tagged('inside.payment_fulfillers');
        foreach ($fulfillers as $fulfiller) {
            if (! $fulfiller->supports($payment->purpose)) {
                continue;
            }
            try {
                $result = $fulfiller->fulfill($verified);
                $payment->forceFill(['fulfilled_at' => CarbonImmutable::now(), 'fulfillment' => $result, 'fulfillment_error' => null])->save();
            } catch (BusinessRuleViolation $violation) {
                $payment->forceFill(['fulfillment_error' => mb_substr($violation->errorCode().': '.$violation->safeMessage(), 0, 255)])->save();
                $this->audit->record('payment.fulfilment_failed', null, 'payment', $payment->id, ['error' => $violation->errorCode()]);
            } catch (Throwable $exception) {
                report($exception);
                $payment->forceFill(['fulfillment_error' => 'INTERNAL_ERROR: the purchase could not be applied.'])->save();
                $this->audit->record('payment.fulfilment_failed', null, 'payment', $payment->id, ['error' => 'INTERNAL_ERROR']);
            }

            return;
        }

        $payment->forceFill(['fulfillment_error' => 'NO_FULFILLER: nothing applies purchases of this kind.'])->save();
    }

    private function announceSuccess(Payment $payment): void
    {
        $receipt = PaymentReceipt::query()->where('payment_id', $payment->id)->first();
        $this->notifications->toCustomer($payment->payer_user_id, 'payment.succeeded', [
            'payment_id' => $payment->id,
            'reference' => $payment->reference,
            'purpose' => $payment->purpose,
            'receipt_number' => $receipt?->number,
            'amount' => (string) $payment->amount_gateway,
            'currency' => $payment->gateway_currency,
            'amount_usd' => bcadd((string) $payment->amount_usd, '0.005', 2),
            'price_currency' => $payment->price_currency,
            ...$this->headline($payment),
        ], 'payment.succeeded:'.$payment->id);
        $this->analytics->record('payment.succeeded', 'payment.succeeded:'.$payment->id, [
            'purpose' => $payment->purpose,
            'method' => $payment->method,
            'amount_usd' => (string) $payment->amount_usd,
        ], $payment->id, $payment->paid_at);
        $this->audit->record('payment.succeeded', null, 'payment', $payment->id, [
            'reference' => $payment->reference,
            'purpose' => $payment->purpose,
            'amount_usd' => (string) $payment->amount_usd,
            'reconciliation_status' => $payment->reconciliation_status,
        ]);
    }

    /**
     * What the payment bought, for the notification title: «باقة نخبة فعّالة»
     * once a package applied, «تمييز عقارك فعّال», «ظهورك المروّج فعّال». A
     * purchase not applied yet is named by its payment line instead.
     *
     * @return array{headline_ar: string, headline_en: string}
     */
    private function headline(Payment $payment): array
    {
        if ($payment->fulfilled_at === null) {
            return ['headline_ar' => $payment->description_ar, 'headline_en' => $payment->description_en];
        }
        $subscription = [VerifiedPayment::PURPOSE_SUBSCRIPTION_NEW, VerifiedPayment::PURPOSE_SUBSCRIPTION_RENEWAL, VerifiedPayment::PURPOSE_SUBSCRIPTION_UPGRADE];
        if (in_array($payment->purpose, $subscription, true)) {
            $versionId = $payment->subject['package_version_id'] ?? null;
            $version = is_string($versionId) ? SubscriptionPackageVersion::query()->whereKey($versionId)->first(['id', 'name_ar', 'name_en']) : null;
            if (! $version instanceof SubscriptionPackageVersion) {
                return ['headline_ar' => $payment->description_ar, 'headline_en' => $payment->description_en];
            }

            return $payment->purpose === VerifiedPayment::PURPOSE_SUBSCRIPTION_RENEWAL
                ? ['headline_ar' => 'تجدّدت باقة '.$version->name_ar, 'headline_en' => $version->name_en.' package renewed']
                : ['headline_ar' => 'باقة '.$version->name_ar.' فعّالة', 'headline_en' => $version->name_en.' package active'];
        }

        return match ($payment->purpose) {
            VerifiedPayment::PURPOSE_LISTING_FEATURING => ['headline_ar' => 'تمييز عقارك فعّال', 'headline_en' => 'Your listing featuring is active'],
            VerifiedPayment::PURPOSE_PROMOTION => ['headline_ar' => 'ظهورك المروّج فعّال', 'headline_en' => 'Your promoted placement is active'],
            default => ['headline_ar' => $payment->description_ar, 'headline_en' => $payment->description_en],
        };
    }

    private function log(string $method, string $source, GatewayReport $report, ?Payment $payment): PaymentGatewayEvent
    {
        $hash = hash('sha256', $source.'|'.json_encode($report->payload));
        $attributes = [
            'payment_id' => $payment?->id,
            'method' => $method,
            'source' => $source,
            'gateway_reference' => $report->gatewayReference,
            'reported_status' => $report->status,
            'reported_amount' => $report->amount,
            'reported_currency' => $report->currency === null ? null : mb_strtoupper($report->currency),
            'payload' => $report->payload,
            'received_at' => CarbonImmutable::now(),
        ];

        try {
            return PaymentGatewayEvent::query()->create($attributes + ['payload_hash' => $hash, 'duplicate' => false, 'outcome' => 'received']);
        } catch (UniqueConstraintViolationException) {
            return PaymentGatewayEvent::query()->create($attributes + [
                'payload_hash' => hash('sha256', $hash.'|duplicate|'.bin2hex(random_bytes(8))),
                'duplicate' => true,
                'outcome' => 'duplicate',
            ]);
        }
    }
}
