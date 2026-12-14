<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M08 PropertyRequests, D1 (FR-REQ-01–06, FR-ADM-02, UC-12–15/37/38/53).
 *
 * A request is private to INSIDE (BR-06/07). Status is one lifecycle column;
 * a merged duplicate is represented as `closed` with closure reason `merged`
 * and a `merged_into_id` link (GAP-003 decision), so it is excluded from the
 * open-request limit and never counted as a separate accepted request.
 *
 * The timeline is append-only. Matches and offers are unique per request and
 * listing so a retried event or a repeated "send offer" cannot duplicate them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 32)->unique('property_requests_reference_uq');
            $table->foreignUuid('seeker_user_id')->constrained('identity_users')->restrictOnDelete();

            // Basic criteria (UC-13): editing any of them on an accepted request returns it to review.
            $table->foreignUuid('purpose_id')->constrained('catalog_property_purposes')->restrictOnDelete();
            $table->foreignUuid('property_type_id')->constrained('catalog_property_types')->restrictOnDelete();
            $table->foreignUuid('region_id')->nullable()->constrained('catalog_regions')->restrictOnDelete();
            $table->foreignUuid('neighborhood_id')->nullable()->constrained('catalog_neighborhoods')->restrictOnDelete();

            /**
             * Budget is an exact decimal range in one currency. Matching never
             * converts between currencies (GAP-011).
             */
            $table->decimal('budget_min', 20, 4);
            $table->decimal('budget_max', 20, 4);
            $table->char('budget_currency', 3);

            // Optional criteria.
            $table->unsignedSmallInteger('rooms')->nullable();
            $table->unsignedInteger('area_sqm')->nullable();
            $table->smallInteger('floor')->nullable();
            $table->string('finishing', 30)->nullable();
            $table->string('furnishing', 20)->nullable();
            $table->string('legal_status', 150)->nullable();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('rent_duration_months')->nullable();

            $table->string('status', 30)->default('pending_review');
            $table->string('rejection_reason_code', 40)->nullable();
            $table->string('rejection_note', 500)->nullable();
            $table->string('closure_reason', 40)->nullable();
            $table->string('closure_note', 500)->nullable();
            $table->string('closed_by_type', 20)->nullable();
            $table->foreignUuid('merged_into_id')->nullable()->constrained('property_requests')->restrictOnDelete();

            $table->foreignUuid('assigned_staff_id')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->dateTime('assigned_at')->nullable();
            $table->foreignUuid('accepted_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->dateTime('accepted_at')->nullable();
            $table->foreignUuid('rejected_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->dateTime('rejected_at')->nullable();
            $table->dateTime('first_offer_at')->nullable();
            $table->dateTime('closed_at')->nullable();

            /**
             * FR-REQ-06 activity clock. A pending continuation question and
             * the UC-15 seven-day "no response" mark are separate columns so
             * the daily job is idempotent.
             */
            $table->dateTime('last_activity_at');
            $table->dateTime('continuation_asked_at')->nullable();
            $table->dateTime('no_response_flagged_at')->nullable();

            /** Staff counter: responses the assigned employee has not yet opened. */
            $table->dateTime('responses_acknowledged_at')->nullable();

            $table->timestamps();

            $table->index(['seeker_user_id', 'status'], 'property_requests_seeker_idx');
            $table->index(['status', 'created_at'], 'property_requests_inbox_idx');
            $table->index(['assigned_staff_id', 'status'], 'property_requests_assignee_idx');
            $table->index(['status', 'last_activity_at'], 'property_requests_activity_idx');
            $table->index(['status', 'purpose_id', 'property_type_id', 'budget_currency'], 'property_requests_matching_idx');
        });

        /**
         * FR-ADM-02 AC-4 timeline. Internal notes and staff-only events are
         * stored with `visible_to_seeker = false` and never reach the app.
         */
        Schema::create('property_request_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('property_requests')->cascadeOnDelete();
            $table->string('event_type', 60);
            $table->string('actor_type', 20);
            $table->uuid('actor_id')->nullable();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->json('payload');
            $table->boolean('visible_to_seeker')->default(true);
            $table->dateTime('occurred_at');
            $table->index(['request_id', 'occurred_at'], 'property_request_events_timeline_idx');
        });

        /** FR-REQ-04 / UC-53 match list, scored for FR-ADM-02 AC-2 ordering. */
        Schema::create('property_request_matches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('property_requests')->cascadeOnDelete();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->unsignedTinyInteger('score');
            $table->dateTime('matched_at');
            $table->dateTime('removed_at')->nullable();
            $table->string('removed_reason', 60)->nullable();
            $table->dateTime('notified_at')->nullable();
            $table->dateTime('seen_at')->nullable();
            $table->timestamps();
            $table->unique(['request_id', 'listing_id'], 'property_request_matches_pair_uq');
            $table->index(['request_id', 'removed_at', 'score'], 'property_request_matches_rank_idx');
            $table->index(['listing_id', 'removed_at'], 'property_request_matches_listing_idx');
            $table->index(['notified_at', 'removed_at'], 'property_request_matches_digest_idx');
        });

        /** FR-REQ-05 / UC-38 offers; one per request and listing. */
        Schema::create('property_request_offers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('request_id')->constrained('property_requests')->cascadeOnDelete();
            $table->foreignUuid('listing_id')->constrained('listings')->restrictOnDelete();
            $table->uuid('batch_id');
            $table->string('note', 1000)->nullable();
            $table->foreignUuid('sent_by')->constrained('staff_users')->restrictOnDelete();
            $table->dateTime('sent_at');
            $table->string('response', 20)->nullable();
            $table->string('response_reason', 500)->nullable();
            $table->dateTime('responded_at')->nullable();
            $table->timestamps();
            $table->unique(['request_id', 'listing_id'], 'property_request_offers_pair_uq');
            $table->index(['request_id', 'sent_at'], 'property_request_offers_request_idx');
            $table->index(['batch_id'], 'property_request_offers_batch_idx');
        });

        /** BR-32: one new-match digest per seeker per calendar day. */
        Schema::create('property_request_match_digests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('seeker_user_id')->constrained('identity_users')->cascadeOnDelete();
            $table->date('digest_date');
            $table->unsignedInteger('matches_count');
            $table->dateTime('sent_at');
            $table->unique(['seeker_user_id', 'digest_date'], 'property_request_match_digests_day_uq');
        });

        /** Administrator-managed operational values for requests (typed, audited). */
        Schema::create('property_request_settings', function (Blueprint $table): void {
            $table->string('key', 80)->primary();
            $table->json('value');
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_request_settings');
        Schema::dropIfExists('property_request_match_digests');
        Schema::dropIfExists('property_request_offers');
        Schema::dropIfExists('property_request_matches');
        Schema::dropIfExists('property_request_events');
        Schema::dropIfExists('property_requests');
    }
};
