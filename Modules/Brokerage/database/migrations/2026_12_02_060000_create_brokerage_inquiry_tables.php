<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M09 Brokerage stage 7: owner-listing inquiries (FR-SRCH-06, UC-09), their
 * follow-up timeline, recorded deals and manually entered commissions
 * (FR-ADM-03, UC-39, BR-04/BR-05).
 *
 * `open_key` is set only while an inquiry is open and is unique, so two
 * concurrent first contacts by one seeker on one listing cannot open two
 * inquiries: the loser attaches a recontact to the winner instead. Deals and
 * commissions are unique per inquiry/deal, so a retried request can never
 * record a second deal, commission or collection.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brokerage_inquiries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('seeker_user_id')->constrained('identity_users')->restrictOnDelete();
            $table->foreignUuid('listing_id')->constrained('listings')->restrictOnDelete();
            $table->string('listing_reference', 32);
            $table->string('channel', 20);
            $table->string('stage', 30)->default('new');
            $table->foreignUuid('assigned_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->dateTime('assigned_at')->nullable();
            $table->string('open_key', 80)->nullable()->unique('brokerage_inquiries_open_key_uq');
            $table->unsignedInteger('contact_count')->default(1);
            $table->dateTime('last_contacted_at');
            $table->dateTime('stage_changed_at');
            $table->dateTime('closed_at')->nullable();
            $table->string('close_reason', 1000)->nullable();
            $table->timestamps();
            $table->index(['stage', 'assigned_staff_id'], 'brokerage_inquiries_queue_idx');
            $table->index(['assigned_staff_id', 'stage'], 'brokerage_inquiries_assignee_idx');
            $table->index(['seeker_user_id', 'created_at'], 'brokerage_inquiries_seeker_idx');
        });

        Schema::create('brokerage_inquiry_activities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('inquiry_id')->constrained('brokerage_inquiries')->restrictOnDelete();
            $table->string('type', 30);
            $table->string('from_stage', 30)->nullable();
            $table->string('to_stage', 30)->nullable();
            $table->string('channel', 20)->nullable();
            $table->text('note')->nullable();
            $table->string('actor_type', 20);
            $table->uuid('actor_id')->nullable();
            $table->foreignUuid('assigned_staff_id')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->dateTime('occurred_at');
            $table->dateTime('created_at');
            $table->index(['inquiry_id', 'occurred_at'], 'brokerage_inquiry_activities_timeline_idx');
            $table->index(['type', 'assigned_staff_id', 'occurred_at'], 'brokerage_inquiry_activities_report_idx');
        });

        Schema::create('brokerage_deals', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('inquiry_id')->unique('brokerage_deals_inquiry_uq')->constrained('brokerage_inquiries')->restrictOnDelete();
            $table->foreignUuid('listing_id')->constrained('listings')->restrictOnDelete();
            $table->foreignUuid('responsible_staff_id')->constrained('staff_users')->restrictOnDelete();
            $table->foreignUuid('recorded_by')->constrained('staff_users')->restrictOnDelete();
            $table->decimal('deal_value', 20, 4);
            $table->char('currency', 3);
            $table->date('deal_date');
            $table->foreignUuid('terms_version_id')->nullable()->constrained('brokerage_terms_versions')->restrictOnDelete();
            $table->unsignedInteger('terms_version_number')->nullable();
            $table->string('note', 2000)->nullable();
            $table->timestamps();
            $table->index(['responsible_staff_id', 'deal_date'], 'brokerage_deals_staff_date_idx');
        });

        Schema::create('brokerage_commissions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('deal_id')->unique('brokerage_commissions_deal_uq')->constrained('brokerage_deals')->restrictOnDelete();
            $table->foreignUuid('inquiry_id')->constrained('brokerage_inquiries')->restrictOnDelete();
            $table->foreignUuid('responsible_staff_id')->constrained('staff_users')->restrictOnDelete();
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('status', 20)->default('due');
            $table->foreignUuid('recorded_by')->constrained('staff_users')->restrictOnDelete();
            $table->dateTime('recorded_at');
            $table->date('collected_at')->nullable();
            $table->foreignUuid('collected_by')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->string('collection_method_note', 500)->nullable();
            $table->dateTime('collection_recorded_at')->nullable();
            $table->timestamps();
            $table->index(['responsible_staff_id', 'status', 'recorded_at'], 'brokerage_commissions_due_idx');
            $table->index(['responsible_staff_id', 'collected_at'], 'brokerage_commissions_collected_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brokerage_commissions');
        Schema::dropIfExists('brokerage_deals');
        Schema::dropIfExists('brokerage_inquiry_activities');
        Schema::dropIfExists('brokerage_inquiries');
    }
};
