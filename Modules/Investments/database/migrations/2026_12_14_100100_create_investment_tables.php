<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M13 Investments (D3): FR-INV-02..06 and FR-ADM-14.
 *
 * Projects and opportunities are shown for interest only (BR-26): no table
 * here holds a payment, wallet, collection account or transaction.
 */
return new class extends Migration
{
    public function up(): void
    {
        /** FR-INV-06: immutable published disclaimer versions; the latest is in force. */
        Schema::create('investment_disclaimer_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('version_number')->unique();
            $table->text('body_ar');
            $table->text('body_en');
            $table->foreignUuid('published_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->dateTime('published_at');
            $table->timestamps();
        });

        Schema::create('investment_projects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('publisher_type', 20);
            $table->foreignUuid('developer_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('identity_users')->nullOnDelete();
            $table->foreignUuid('created_by_staff_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->foreignUuid('region_id')->constrained('catalog_regions')->restrictOnDelete();
            $table->foreignUuid('neighborhood_id')->nullable()->constrained('catalog_neighborhoods')->restrictOnDelete();
            $table->string('address_line', 300)->nullable();
            $table->text('current_status_note')->nullable();
            /** The approved, publicly shown percentage once published (FR-INV-03 AC-2). */
            $table->unsignedTinyInteger('completion_percentage');
            $table->date('delivery_date');
            $table->string('payment_method', 20);
            $table->string('status', 40)->default('draft');
            $table->unsignedInteger('submission_version')->default(0);
            $table->text('last_decision_reason')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'published_at']);
            $table->index(['developer_organization_id', 'status']);
        });

        Schema::create('investment_project_units', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('investment_projects')->cascadeOnDelete();
            $table->string('details', 500);
            $table->decimal('area_sqm', 12, 2);
            $table->decimal('price_amount', 20, 4);
            $table->char('price_currency', 3);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
            $table->index(['project_id', 'display_order']);
        });

        /** FR-INV-02 AC-2: derived from the units, one row per currency. */
        Schema::create('investment_project_price_ranges', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('investment_projects')->cascadeOnDelete();
            $table->char('currency', 3);
            $table->decimal('min_price', 20, 4);
            $table->decimal('max_price', 20, 4);
            $table->unsignedInteger('unit_count');
            $table->timestamps();
            $table->unique(['project_id', 'currency'], 'investment_price_ranges_currency_uq');
            $table->index(['currency', 'min_price', 'max_price'], 'inv_price_ranges_currency_price_idx');
        });

        Schema::create('investment_progress_updates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('investment_projects')->cascadeOnDelete();
            $table->unsignedTinyInteger('percentage');
            $table->unsignedTinyInteger('previous_percentage');
            $table->text('note');
            $table->boolean('is_decrease')->default(false);
            $table->text('decrease_reason')->nullable();
            $table->string('status', 40)->default('pending_review');
            /** Set only while pending: one pending update per project. */
            $table->uuid('pending_project_id')->nullable()->unique();
            $table->foreignUuid('submitted_by_user_id')->nullable()->constrained('identity_users')->nullOnDelete();
            $table->dateTime('submitted_at');
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamps();
            $table->index(['project_id', 'status', 'decided_at']);
        });

        Schema::create('investment_project_media', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('project_id')->constrained('investment_projects')->cascadeOnDelete();
            $table->foreignUuid('progress_update_id')->nullable()->constrained('investment_progress_updates')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('disk', 40)->default('local');
            $table->string('path');
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
            $table->index(['project_id', 'kind', 'display_order']);
        });

        Schema::create('investment_opportunities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('publisher_type', 20);
            $table->foreignUuid('company_organization_id')->nullable()->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('created_by_user_id')->nullable()->constrained('identity_users')->nullOnDelete();
            $table->foreignUuid('created_by_staff_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->string('kind', 30);
            $table->string('title', 200);
            $table->text('underlying_description');
            $table->foreignUuid('region_id')->nullable()->constrained('catalog_regions')->restrictOnDelete();
            $table->char('currency', 3);
            $table->decimal('total_cost_amount', 20, 4);
            $table->decimal('minimum_participation_amount', 20, 4);
            $table->date('collection_closes_on');
            $table->date('investment_starts_on');
            $table->decimal('expected_return_percentage', 7, 2);
            $table->string('expected_return_note', 500)->nullable();
            $table->date('funds_return_on');
            $table->unsignedTinyInteger('completion_percentage')->default(0);
            $table->string('status', 40)->default('draft');
            $table->unsignedInteger('submission_version')->default(0);
            $table->text('last_decision_reason')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'published_at']);
            $table->index(['company_organization_id', 'status']);
        });

        Schema::create('investment_opportunity_files', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('opportunity_id')->constrained('investment_opportunities')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->boolean('is_public')->default(false);
            $table->string('disk', 40)->default('local');
            $table->string('path');
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
            $table->index(['opportunity_id', 'kind', 'display_order'], 'inv_opportunity_files_kind_order_idx');
        });

        /** FR-INV-05: one registration per seeker per opportunity; reaches INSIDE only. */
        Schema::create('investment_interests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('opportunity_id')->constrained('investment_opportunities')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('identity_users')->cascadeOnDelete();
            $table->decimal('expected_amount', 20, 4)->nullable();
            $table->char('currency', 3);
            $table->foreignUuid('disclaimer_version_id')->constrained('investment_disclaimer_versions')->restrictOnDelete();
            $table->dateTime('acknowledged_at');
            $table->timestamps();
            $table->unique(['opportunity_id', 'user_id'], 'investment_interests_seeker_uq');
        });

        /** FR-ADM-14 / UC-51 review queue for projects, progress updates and opportunities. */
        Schema::create('investment_review_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('subject_type', 30);
            $table->uuid('subject_id');
            $table->unsignedInteger('submission_version')->default(1);
            $table->foreignUuid('project_id')->nullable()->constrained('investment_projects')->cascadeOnDelete();
            $table->foreignUuid('opportunity_id')->nullable()->constrained('investment_opportunities')->cascadeOnDelete();
            $table->string('status', 20)->default('open');
            $table->dateTime('submitted_at');
            $table->foreignUuid('claimed_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->char('claim_token', 64)->nullable();
            $table->dateTime('claim_expires_at')->nullable();
            $table->string('decision', 30)->nullable();
            $table->text('decision_reason')->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->unsignedInteger('review_seconds')->nullable();
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id', 'submission_version'], 'investment_review_subject_uq');
            $table->index(['status', 'subject_type', 'submitted_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_review_tasks');
        Schema::dropIfExists('investment_interests');
        Schema::dropIfExists('investment_opportunity_files');
        Schema::dropIfExists('investment_opportunities');
        Schema::dropIfExists('investment_project_media');
        Schema::dropIfExists('investment_progress_updates');
        Schema::dropIfExists('investment_project_price_ranges');
        Schema::dropIfExists('investment_project_units');
        Schema::dropIfExists('investment_projects');
        Schema::dropIfExists('investment_disclaimer_versions');
    }
};
