<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Commission ledger (FR-ADM-03, business decision 2026-12-22): a commission
 * may be collected in several offline instalments, a collection may be
 * reversed with a reason, and the amount may be corrected with a reason.
 * Nothing is overwritten: every collection and correction is its own row.
 *
 * Existing fully collected commissions get one collection row carrying their
 * whole amount, so the ledger and the totals agree from the start.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brokerage_commissions', function (Blueprint $table): void {
            $table->decimal('collected_amount', 20, 4)->default(0);
        });

        Schema::create('brokerage_commission_collections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('commission_id')->constrained('brokerage_commissions')->restrictOnDelete();
            $table->decimal('amount', 20, 4);
            $table->date('collected_on');
            $table->string('method_note', 500);
            $table->foreignUuid('recorded_by')->constrained('staff_users')->restrictOnDelete();
            $table->dateTime('recorded_at');
            $table->dateTime('reversed_at')->nullable();
            $table->foreignUuid('reversed_by')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->string('reversal_reason', 1000)->nullable();
            $table->timestamps();
            $table->index(['commission_id', 'reversed_at'], 'brokerage_commission_collections_commission_idx');
            $table->index(['collected_on', 'reversed_at'], 'brokerage_commission_collections_date_idx');
        });

        Schema::create('brokerage_commission_adjustments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('commission_id')->constrained('brokerage_commissions')->restrictOnDelete();
            $table->decimal('old_amount', 20, 4);
            $table->decimal('new_amount', 20, 4);
            $table->string('reason', 1000);
            $table->foreignUuid('adjusted_by')->constrained('staff_users')->restrictOnDelete();
            $table->dateTime('adjusted_at');
            $table->timestamps();
            $table->index(['commission_id', 'adjusted_at'], 'brokerage_commission_adjustments_commission_idx');
        });

        DB::table('brokerage_commissions')->where('status', 'collected')->orderBy('id')->each(function (object $commission): void {
            DB::table('brokerage_commission_collections')->insert([
                'id' => (string) Str::uuid(),
                'commission_id' => $commission->id,
                'amount' => $commission->amount,
                'collected_on' => $commission->collected_at,
                'method_note' => $commission->collection_method_note ?? 'Recorded before the commission ledger',
                'recorded_by' => $commission->collected_by ?? $commission->recorded_by,
                'recorded_at' => $commission->collection_recorded_at ?? $commission->updated_at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('brokerage_commissions')->where('id', $commission->id)->update(['collected_amount' => $commission->amount]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brokerage_commission_adjustments');
        Schema::dropIfExists('brokerage_commission_collections');
        Schema::table('brokerage_commissions', function (Blueprint $table): void {
            $table->dropColumn('collected_amount');
        });
    }
};
