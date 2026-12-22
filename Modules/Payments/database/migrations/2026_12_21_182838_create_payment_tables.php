<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M11 Payments (D2): one row per checkout, the append-only log of gateway
 * notifications, one receipt per successful payment (FR-PAY-04 AC-1), the
 * account transactions of each payer (FR-ADM-13), administrator-managed
 * payment settings, and gap-free numbering for references and receipts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 32)->unique();
            $table->foreignUuid('payer_user_id')->constrained('identity_users')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->string('purpose', 40);
            $table->json('subject');
            $table->string('description_ar', 255);
            $table->string('description_en', 255);
            $table->decimal('price_usd', 18, 4);
            $table->decimal('discount_usd', 18, 4)->default(0);
            $table->decimal('amount_usd', 18, 4);
            $table->string('price_currency', 3)->default('USD');
            $table->decimal('exchange_rate', 24, 10);
            $table->dateTime('rate_effective_at')->nullable();
            $table->decimal('amount_gateway', 18, 2);
            $table->string('gateway_currency', 3);
            $table->string('method', 30);
            $table->string('status', 20)->default('pending');
            $table->string('gateway_reference', 120)->nullable();
            $table->text('checkout_url')->nullable();
            $table->dateTime('expires_at');
            $table->dateTime('paid_at')->nullable();
            $table->dateTime('failed_at')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->decimal('gateway_amount_received', 18, 2)->nullable();
            $table->dateTime('fulfilled_at')->nullable();
            $table->json('fulfillment')->nullable();
            $table->string('fulfillment_error', 255)->nullable();
            $table->string('reconciliation_status', 20)->default('unmatched');
            $table->dateTime('reconciled_at')->nullable();
            $table->dateTime('last_gateway_check_at')->nullable();
            $table->timestamps();
            $table->unique(['method', 'gateway_reference'], 'payments_gateway_reference_uq');
            $table->index(['status', 'expires_at'], 'payments_pending_idx');
            $table->index(['organization_id', 'created_at'], 'payments_organization_idx');
            $table->index(['payer_user_id', 'created_at'], 'payments_payer_idx');
        });

        Schema::create('payment_gateway_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('method', 30);
            $table->string('source', 20);
            $table->string('gateway_reference', 120)->nullable();
            $table->string('reported_status', 20)->nullable();
            $table->decimal('reported_amount', 18, 2)->nullable();
            $table->string('reported_currency', 3)->nullable();
            $table->string('payload_hash', 64);
            $table->json('payload');
            $table->boolean('duplicate')->default(false);
            $table->string('outcome', 40);
            $table->dateTime('received_at');
            $table->timestamps();
            $table->unique(['method', 'payload_hash'], 'payment_gateway_events_dedupe_uq');
            $table->index(['payment_id', 'received_at'], 'payment_gateway_events_payment_idx');
        });

        Schema::create('payment_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('payment_id')->unique()->constrained('payments')->restrictOnDelete();
            $table->string('number', 32)->unique();
            $table->dateTime('issued_at');
            $table->string('item_ar', 255);
            $table->string('item_en', 255);
            $table->decimal('price_usd', 18, 4);
            $table->decimal('discount_usd', 18, 4)->default(0);
            $table->decimal('amount_usd', 18, 4);
            $table->decimal('exchange_rate', 24, 10);
            $table->decimal('amount_collected', 18, 2);
            $table->string('collected_currency', 3);
            $table->string('method', 30);
            $table->string('gateway_reference', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('account_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('payer_user_id')->constrained('identity_users')->restrictOnDelete();
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignUuid('payment_id')->constrained('payments')->restrictOnDelete();
            $table->string('type', 20);
            $table->string('description_ar', 255);
            $table->string('description_en', 255);
            $table->decimal('amount_usd', 18, 4);
            $table->decimal('amount_collected', 18, 2);
            $table->string('collected_currency', 3);
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->unique(['payment_id', 'type'], 'account_transactions_payment_type_uq');
            $table->index(['organization_id', 'occurred_at'], 'account_transactions_organization_idx');
            $table->index(['payer_user_id', 'occurred_at'], 'account_transactions_payer_idx');
        });

        Schema::create('payment_settings', function (Blueprint $table): void {
            $table->string('key', 80)->primary();
            $table->json('value');
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_counters', function (Blueprint $table): void {
            $table->string('name', 40)->primary();
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_counters');
        Schema::dropIfExists('payment_settings');
        Schema::dropIfExists('account_transactions');
        Schema::dropIfExists('payment_receipts');
        Schema::dropIfExists('payment_gateway_events');
        Schema::dropIfExists('payments');
    }
};
