<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M12 Services, D1 (FR-SRV-01/02, FR-ADM-08, UC-16/44, BR-28).
 *
 * The catalog of value-added services is administrator-managed; a price is
 * informational only and shown when set (FR-SRV-01 AC-3). No payment column
 * exists: BR-28 collects services outside the application.
 *
 * Requests are never deleted. Every status change is an append-only history
 * row, which is also the deduplication identity of the requester notification.
 * Internal notes live in their own table so no customer-facing read can
 * accidentally include them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_types', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 60)->unique();
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->decimal('price_amount', 20, 4)->nullable();
            $table->char('price_currency', 3)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('service_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 32)->unique();
            $table->foreignUuid('requester_user_id')->constrained('identity_users')->restrictOnDelete();
            $table->foreignUuid('service_type_id')->constrained('service_types')->restrictOnDelete();
            $table->foreignUuid('listing_id')->nullable()->constrained('listings')->nullOnDelete();
            $table->foreignUuid('region_id')->constrained('catalog_regions')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->string('preferred_contact_time', 120)->nullable();
            $table->string('status', 20)->default('new');
            $table->foreignUuid('assigned_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->dateTime('assigned_at')->nullable();
            $table->dateTime('executed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancelled_by_type', 20)->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
            $table->index(['status', 'assigned_staff_id'], 'service_requests_queue_idx');
            $table->index(['assigned_staff_id', 'status'], 'service_requests_assignee_idx');
            $table->index(['requester_user_id', 'created_at'], 'service_requests_requester_idx');
        });

        Schema::create('service_request_status_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_request_id')->constrained('service_requests')->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('actor_type', 20);
            $table->uuid('actor_id');
            $table->text('note')->nullable();
            $table->dateTime('occurred_at');
            $table->index(['service_request_id', 'occurred_at'], 'service_request_history_timeline_idx');
        });

        Schema::create('service_request_notes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_request_id')->constrained('service_requests')->cascadeOnDelete();
            $table->foreignUuid('staff_id')->constrained('staff_users')->restrictOnDelete();
            $table->text('body');
            $table->dateTime('created_at');
            $table->index(['service_request_id', 'created_at'], 'service_request_notes_timeline_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_request_notes');
        Schema::dropIfExists('service_request_status_history');
        Schema::dropIfExists('service_requests');
        Schema::dropIfExists('service_types');
    }
};
