<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M05 Listings write slice (FR-LST-01–10).
 *
 * The `listings` row stays the published projection the search reads. Content
 * a publisher writes lives in immutable-once-submitted revisions, so an edit to
 * a published listing is reviewed while the approved revision stays visible
 * (FR-LST-05 AC-1). Moderation state, visibility (hidden) and availability
 * (archived/availability cycle) are separate fields, per STATE_TRANSITIONS.
 *
 * Additive only: the earlier read-model migration has run on existing
 * databases, so columns are added or relaxed here rather than edited there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            // A never-approved draft has no published content yet.
            $table->uuid('property_type_id')->nullable()->change();
            $table->uuid('purpose_id')->nullable()->change();
            $table->uuid('region_id')->nullable()->change();
            $table->string('title_ar', 200)->nullable()->change();
            $table->decimal('price_amount', 20, 4)->nullable()->change();
            $table->char('price_currency', 3)->nullable()->change();

            $table->string('publisher_type', 20)->default('owner');
            $table->uuid('approved_revision_id')->nullable();
            $table->uuid('pending_revision_id')->nullable();
            $table->unsignedInteger('revision_counter')->default(0);
            $table->string('hidden_reason', 40)->nullable();
            $table->string('archive_reason', 20)->nullable();
            $table->dateTime('first_submitted_at')->nullable();
            $table->dateTime('availability_due_at')->nullable();
            $table->dateTime('availability_confirmed_at')->nullable();
            $table->string('last_decision_reason_code', 80)->nullable();
            $table->string('last_decision_note', 2000)->nullable();
            $table->dateTime('featured_from')->nullable();
            $table->index(['availability_due_at'], 'listings_availability_due_idx');
            $table->index(['hidden_reason'], 'listings_hidden_reason_idx');
        });

        Schema::create('listing_revisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->unsignedInteger('revision_number');
            $table->string('status', 30)->default('draft');
            $table->json('payload');
            $table->foreignUuid('created_by_user_id')->constrained('identity_users')->restrictOnDelete();
            $table->foreignUuid('brokerage_consent_id')->nullable()->constrained('brokerage_consents')->restrictOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->uuid('decided_by')->nullable();
            $table->string('decision_reason_code', 80)->nullable();
            $table->string('decision_note', 2000)->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'revision_number'], 'listing_revisions_number_uq');
            $table->index(['status', 'submitted_at'], 'listing_revisions_queue_idx');
        });

        /**
         * Images now belong to a revision; the public set is the approved
         * revision's. `path` is the original, kept for the team; `display_path`
         * is the watermarked variant shown publicly for owner listings
         * (FR-LST-02 AC-1).
         */
        Schema::table('listing_images', function (Blueprint $table): void {
            $table->foreignUuid('revision_id')->nullable()->constrained('listing_revisions')->cascadeOnDelete();
            $table->string('display_path', 500)->nullable();
            $table->string('display_disk', 40)->nullable();
            $table->index(['revision_id', 'display_order'], 'listing_images_revision_order_idx');
        });

        /** FR-LST-05 AC-2: every approved price change is kept. */
        Schema::create('listing_price_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignUuid('revision_id')->constrained('listing_revisions')->cascadeOnDelete();
            $table->decimal('old_amount', 20, 4)->nullable();
            $table->char('old_currency', 3)->nullable();
            $table->decimal('new_amount', 20, 4);
            $table->char('new_currency', 3);
            $table->dateTime('changed_at');
            $table->index(['listing_id', 'changed_at'], 'listing_price_changes_listing_idx');
        });

        /**
         * FR-LST-06: one availability question per listing and 30-day cycle.
         * The unique cycle makes the scheduler idempotent.
         */
        Schema::create('listing_availability_checks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->unsignedInteger('cycle_number');
            $table->dateTime('asked_at');
            $table->dateTime('respond_by');
            $table->dateTime('responded_at')->nullable();
            $table->string('response', 20)->nullable();
            $table->string('outcome', 30)->nullable();
            $table->dateTime('outcome_at')->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'cycle_number'], 'listing_availability_cycle_uq');
            $table->index(['responded_at', 'respond_by'], 'listing_availability_due_idx');
        });

        /** FR-LST-06 AC-3: an owner who does not answer gets a call from the team. */
        Schema::create('listing_contact_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignUuid('availability_check_id')->unique('listing_contact_tasks_check_uq')->constrained('listing_availability_checks')->cascadeOnDelete();
            $table->string('status', 20)->default('open');
            $table->foreignUuid('assigned_staff_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->string('resolution_note', 1000)->nullable();
            $table->dateTime('resolved_at')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'created_at'], 'listing_contact_tasks_status_idx');
        });

        /**
         * FR-LST-09 D1: office package-credit featuring. Credit is consumed on
         * activation and returned if cancelled before the start.
         */
        Schema::create('listing_featurings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->uuid('subscription_id');
            $table->uuid('feature_usage_id')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->dateTime('cancelled_at')->nullable();
            $table->boolean('credit_returned')->default(false);
            $table->timestamps();
            $table->index(['listing_id', 'ends_at'], 'listing_featurings_listing_idx');
        });

        /** Administrator-managed operational values for listings (typed, audited). */
        Schema::create('listing_settings', function (Blueprint $table): void {
            $table->string('key', 80)->primary();
            $table->json('value');
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_settings');
        Schema::dropIfExists('listing_featurings');
        Schema::dropIfExists('listing_contact_tasks');
        Schema::dropIfExists('listing_availability_checks');
        Schema::dropIfExists('listing_price_changes');
        /**
         * The foreign key goes first. MySQL backs the revision_id foreign key
         * with the composite (revision_id, display_order) index, so dropping
         * that index while the key exists fails with error 1553. SQLite does
         * not enforce this, which is why only the MySQL rollback exposed it.
         */
        Schema::table('listing_images', function (Blueprint $table): void {
            $table->dropForeign(['revision_id']);
        });
        Schema::table('listing_images', function (Blueprint $table): void {
            $table->dropIndex('listing_images_revision_order_idx');
            $table->dropColumn(['revision_id', 'display_path', 'display_disk']);
        });
        Schema::dropIfExists('listing_revisions');
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropIndex('listings_availability_due_idx');
            $table->dropIndex('listings_hidden_reason_idx');
            $table->dropColumn([
                'publisher_type', 'approved_revision_id', 'pending_revision_id', 'revision_counter', 'hidden_reason',
                'archive_reason', 'first_submitted_at', 'availability_due_at', 'availability_confirmed_at',
                'last_decision_reason_code', 'last_decision_note', 'featured_from',
            ]);
        });
    }
};
