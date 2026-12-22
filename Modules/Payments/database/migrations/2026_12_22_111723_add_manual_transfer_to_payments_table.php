<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manual transfer collection (Sham Cash by QR code): how a payment is
 * collected, the payer's uploaded transfer receipt, and the staff review that
 * confirms or rejects it. The receipt hash and the transfer number let a
 * receipt be used for one payment only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->string('collection', 20)->default('gateway')->after('method');
            $table->string('proof_path', 255)->nullable()->after('last_gateway_check_at');
            $table->string('proof_mime', 100)->nullable()->after('proof_path');
            $table->unsignedInteger('proof_size_bytes')->nullable()->after('proof_mime');
            $table->string('proof_hash', 64)->nullable()->after('proof_size_bytes');
            $table->string('proof_transaction_reference', 120)->nullable()->after('proof_hash');
            $table->dateTime('proof_submitted_at')->nullable()->after('proof_transaction_reference');
            $table->string('review_decision', 10)->nullable()->after('proof_submitted_at');
            $table->uuid('reviewed_by')->nullable()->after('review_decision');
            $table->dateTime('reviewed_at')->nullable()->after('reviewed_by');
            $table->string('review_note', 500)->nullable()->after('reviewed_at');
            $table->index('proof_hash', 'payments_proof_hash_idx');
            $table->index(['method', 'proof_transaction_reference'], 'payments_proof_reference_idx');
            $table->index(['status', 'proof_submitted_at'], 'payments_review_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_review_queue_idx');
            $table->dropIndex('payments_proof_reference_idx');
            $table->dropIndex('payments_proof_hash_idx');
            $table->dropColumn([
                'collection', 'proof_path', 'proof_mime', 'proof_size_bytes', 'proof_hash', 'proof_transaction_reference',
                'proof_submitted_at', 'review_decision', 'reviewed_by', 'reviewed_at', 'review_note',
            ]);
        });
    }
};
