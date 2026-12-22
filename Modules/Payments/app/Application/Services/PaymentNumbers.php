<?php

namespace Modules\Payments\Application\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Gap-free numbering for payment references and receipts. Each counter row is
 * locked while it is incremented, so two checkouts never share a number and a
 * rolled-back checkout leaves no hole in the receipt sequence.
 */
final class PaymentNumbers
{
    public function paymentReference(CarbonImmutable $at): string
    {
        return 'PAY-'.$at->format('ymd').'-'.str_pad((string) $this->next('payment'), 6, '0', STR_PAD_LEFT);
    }

    /** Receipts are numbered per calendar year: RCP-2026-000001. */
    public function receiptNumber(CarbonImmutable $at): string
    {
        $year = $at->format('Y');

        return 'RCP-'.$year.'-'.str_pad((string) $this->next('receipt:'.$year), 6, '0', STR_PAD_LEFT);
    }

    private function next(string $name): int
    {
        return DB::transaction(function () use ($name): int {
            $row = DB::table('payment_counters')->where('name', $name)->lockForUpdate()->first();
            if ($row === null) {
                DB::table('payment_counters')->insert(['name' => $name, 'value' => 1, 'created_at' => now(), 'updated_at' => now()]);

                return 1;
            }
            $value = (int) $row->value + 1;
            DB::table('payment_counters')->where('name', $name)->update(['value' => $value, 'updated_at' => now()]);

            return $value;
        });
    }
}
