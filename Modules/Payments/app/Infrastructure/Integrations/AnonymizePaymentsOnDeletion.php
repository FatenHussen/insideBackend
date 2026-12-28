<?php

namespace Modules\Payments\Infrastructure\Integrations;

use App\Shared\Contracts\CustomerDeletionParticipant;
use Illuminate\Support\Facades\Storage;
use Modules\Payments\Infrastructure\Persistence\Models\Payment;

/**
 * FR-AUTH-07: a deleted account's financial records are kept (amounts,
 * receipts, account transactions and `payer_user_id` stay for accounting and
 * reconciliation), but what the payer wrote or uploaded goes: the note on a
 * transfer receipt is cleared and the receipt image is deleted. The image
 * hash stays, so a reused receipt is still caught. Safe to run again.
 */
final class AnonymizePaymentsOnDeletion implements CustomerDeletionParticipant
{
    public function key(): string
    {
        return 'financial_records.anonymize';
    }

    public function handle(string $userId): void
    {
        Payment::query()->where('payer_user_id', $userId)
            ->where(fn ($query) => $query->whereNotNull('proof_path')->orWhereNotNull('proof_note'))
            ->chunkById(100, function ($payments): void {
                foreach ($payments as $payment) {
                    /** @var Payment $payment */
                    if (is_string($payment->proof_path) && $payment->proof_path !== '') {
                        Storage::disk(Payment::PROOF_DISK)->delete($payment->proof_path);
                    }
                    Payment::query()->whereKey($payment->id)->update(['proof_note' => null, 'proof_path' => null, 'updated_at' => now()]);
                }
            });
    }
}
