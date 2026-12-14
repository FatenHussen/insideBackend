<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M07 Moderation, D1 (FR-ADM-01, FR-LST-04/10, FR-SRCH-09, UC-35/54).
 *
 * Moderation owns review tasks, their time-limited claims and decisions,
 * reports and duplicate candidates. It never writes listing rows: decisions
 * go through the Listings review contract.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_review_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('subject_type', 40);
            $table->uuid('subject_id');
            $table->uuid('listing_id')->index();
            $table->string('queue', 20);
            $table->string('status', 20)->default('open');
            $table->dateTime('submitted_at');
            $table->foreignUuid('claimed_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->char('claim_token', 64)->nullable();
            $table->dateTime('claim_expires_at')->nullable();
            $table->string('decision', 30)->nullable();
            $table->string('reason_code', 80)->nullable();
            $table->string('reason_note', 2000)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->unsignedInteger('review_seconds')->nullable();
            $table->timestamps();
            $table->unique(['subject_type', 'subject_id'], 'moderation_review_tasks_subject_uq');
            $table->index(['status', 'queue', 'submitted_at'], 'moderation_review_tasks_queue_idx');
        });

        /** FR-LST-04 AC-2: an editable list of rejection reasons. */
        Schema::create('moderation_rejection_reasons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 80)->unique();
            $table->string('label_ar', 200);
            $table->string('label_en', 200);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });

        /** FR-SRCH-09: one report per reporter, listing and reason (AC-3). */
        Schema::create('moderation_listing_reports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignUuid('reporter_user_id')->constrained('identity_users')->cascadeOnDelete();
            $table->string('reason', 40);
            $table->string('description', 1000)->nullable();
            $table->string('status', 20)->default('open');
            $table->string('resolution', 30)->nullable();
            $table->string('resolution_note', 1000)->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'reporter_user_id', 'reason'], 'moderation_listing_reports_uq');
            $table->index(['status', 'created_at'], 'moderation_listing_reports_status_idx');
        });

        /** FR-LST-10: candidates only; detection never deletes or hides by itself. */
        Schema::create('moderation_duplicate_candidates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->foreignUuid('similar_listing_id')->constrained('listings')->cascadeOnDelete();
            $table->uuid('revision_id')->nullable();
            $table->decimal('score', 5, 4);
            $table->json('signals');
            $table->string('status', 20)->default('open');
            $table->foreignUuid('decided_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['listing_id', 'similar_listing_id'], 'moderation_duplicates_pair_uq');
            $table->index(['status', 'score'], 'moderation_duplicates_status_idx');
        });

        $now = now();
        $reasons = [
            ['incomplete_information', 'معلومات ناقصة', 'Incomplete information'],
            ['images_not_matching', 'الصور غير مطابقة أو غير واضحة', 'Images do not match or are unclear'],
            ['incorrect_price', 'السعر غير صحيح', 'Incorrect price'],
            ['duplicate_listing', 'إعلان مكرر', 'Duplicate listing'],
            ['contact_details_in_content', 'وجود بيانات تواصل في المحتوى', 'Contact details in the content'],
            ['prohibited_content', 'محتوى مخالف', 'Prohibited content'],
            ['other', 'سبب آخر', 'Other'],
        ];
        foreach ($reasons as $order => [$code, $ar, $en]) {
            DB::table('moderation_rejection_reasons')->insert([
                'id' => (string) str()->uuid(), 'code' => $code, 'label_ar' => $ar, 'label_en' => $en,
                'is_active' => true, 'display_order' => $order, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_duplicate_candidates');
        Schema::dropIfExists('moderation_listing_reports');
        Schema::dropIfExists('moderation_rejection_reasons');
        Schema::dropIfExists('moderation_review_tasks');
    }
};
