<?php

namespace Modules\Payments\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Contracts\NotificationDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Identity\Infrastructure\Persistence\Models\User;
use Modules\Payments\Domain\Exceptions\PaymentException;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;
use RuntimeException;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Throwable;

/**
 * The payer's side of a manual transfer: after paying by the QR code, the
 * payer uploads the transfer receipt (a screenshot) with an optional note.
 * The payment then waits for staff review, and the staff who review payments
 * are told.
 *
 * Until staff decide, the payer may replace the receipt. One receipt image
 * backs one payment only.
 */
final class PaymentProofs
{
    public function __construct(private NotificationDispatcher $notifications, private AuditRecorder $audit) {}

    /** @throws PaymentException */
    public function submit(Payment $payment, User $payer, UploadedFile $image, ?string $note, ?CarbonImmutable $now = null): Payment
    {
        $now ??= CarbonImmutable::now();
        if (! $payment->isManualTransfer()) {
            throw PaymentException::notManualTransfer();
        }
        self::assertAcceptsProof($payment, $now);

        $realPath = $image->getRealPath();
        $hash = is_string($realPath) ? hash_file('sha256', $realPath) : false;
        if (! is_string($hash)) {
            throw new RuntimeException('The transfer receipt could not be read.');
        }
        $sameImage = Payment::query()->whereKeyNot($payment->id)->where('proof_hash', $hash)
            ->whereIn('status', [Payment::STATUS_UNDER_REVIEW, Payment::STATUS_SUCCEEDED])->exists();
        if ($sameImage) {
            throw PaymentException::proofAlreadyUsed();
        }
        $note = $note === null || trim($note) === '' ? null : trim($note);

        $path = $image->store(Payment::PROOF_DIRECTORY.'/'.$now->format('Y/m'), Payment::PROOF_DISK);
        if (! is_string($path)) {
            throw new RuntimeException('The transfer receipt could not be stored.');
        }

        try {
            [$updated, $previousPath] = DB::transaction(function () use ($payment, $image, $hash, $path, $note, $now): array {
                $locked = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                self::assertAcceptsProof($locked, $now);
                $previousPath = $locked->proof_path;
                $locked->forceFill([
                    'status' => Payment::STATUS_UNDER_REVIEW,
                    'proof_path' => $path,
                    'proof_mime' => $image->getMimeType(),
                    'proof_size_bytes' => $image->getSize(),
                    'proof_hash' => $hash,
                    'proof_note' => $note,
                    'proof_submitted_at' => $now,
                ])->save();

                return [$locked, $previousPath];
            });
        } catch (Throwable $exception) {
            Storage::disk(Payment::PROOF_DISK)->delete($path);

            throw $exception;
        }

        if (is_string($previousPath) && $previousPath !== $path) {
            Storage::disk(Payment::PROOF_DISK)->delete($previousPath);
        }
        $this->audit->record('payment.transfer_receipt_submitted', $payer, 'payment', $updated->id, [
            'reference' => $updated->reference,
            'replaced' => $previousPath !== null,
        ]);
        $this->notifyReviewers($updated, $hash);

        return $updated;
    }

    /**
     * Other payments that carry the same receipt image, for the reviewer to
     * see (any status).
     *
     * @return list<array{id: string, reference: string, status: string, payer_user_id: string}>
     */
    public function matches(Payment $payment): array
    {
        if ($payment->proof_hash === null) {
            return [];
        }

        return Payment::query()->whereKeyNot($payment->id)->where('proof_hash', $payment->proof_hash)
            ->latest('created_at')->limit(20)->get()
            ->map(fn (Payment $other): array => [
                'id' => $other->id,
                'reference' => $other->reference,
                'status' => $other->status,
                'payer_user_id' => $other->payer_user_id,
            ])->values()->all();
    }

    /**
     * A receipt is accepted while the payment waits for it (and its upload
     * window is open) or while it is under review, never after a decision.
     *
     * @throws PaymentException
     */
    private static function assertAcceptsProof(Payment $payment, CarbonImmutable $now): void
    {
        $waiting = $payment->status === Payment::STATUS_PENDING && $payment->expires_at->greaterThan($now);
        if (! $waiting && $payment->status !== Payment::STATUS_UNDER_REVIEW) {
            throw PaymentException::notAwaitingProof();
        }
    }

    /** The staff who review payments hear of a new receipt; a replaced receipt notifies again. */
    private function notifyReviewers(Payment $payment, string $hash): void
    {
        try {
            $reviewers = StaffUser::query()->permission('payments.reconcile')->where('status', 'active')->pluck('id');
        } catch (PermissionDoesNotExist) {
            return;
        }

        foreach ($reviewers as $staffId) {
            $this->notifications->toStaff((string) $staffId, 'payment.transfer_receipt_submitted', [
                'payment_id' => $payment->id,
                'reference' => $payment->reference,
                'amount' => (string) $payment->amount_gateway,
                'currency' => $payment->gateway_currency,
            ], 'payment.transfer_receipt_submitted:'.$payment->id.':'.substr($hash, 0, 16));
        }
    }
}
