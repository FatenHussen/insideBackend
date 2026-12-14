<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D2 — FR-OFC-08 / UC-27 / UC-50 / BR-37: an office asks INSIDE to publish a
 * listing on INSIDE's social accounts within its package's monthly quota.
 *
 * The quota window is the subscription month the request falls in, so the
 * allowance renews monthly and never carries over. A listing can be requested
 * once per office and window; the unique key makes a retried request safe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_publication_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('reference', 32)->unique();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->foreignUuid('listing_id')->constrained('listings')->restrictOnDelete();
            $table->foreignUuid('requested_by')->constrained('identity_users')->restrictOnDelete();
            $table->dateTime('period_start');
            $table->dateTime('period_end');
            $table->string('status', 20)->default('new');
            $table->dateTime('scheduled_for')->nullable();
            $table->string('post_url', 500)->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignUuid('handled_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->string('staff_note', 1000)->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'listing_id', 'period_start'], 'social_publication_listing_period_uq');
            $table->index(['subscription_id', 'period_start', 'status'], 'social_publication_quota_idx');
            $table->index(['status', 'created_at'], 'social_publication_queue_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_publication_requests');
    }
};
