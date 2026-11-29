<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M10 Subscriptions core for D1: packages with immutable versions (FR-ADM-05),
 * the one-month trial bound to a commercial registration (FR-OFC-02 / BR-14),
 * manual activation with reason and duration (FR-ADM-07), office-specific
 * special discounts (FR-ADM-06), quota/credit consumption counters and the
 * expiry notice ledger (FR-OFC-03 / FR-OFC-04).
 *
 * Monetary columns store approved package prices only. No proration, upgrade
 * price-difference or FX arithmetic is implemented here: BR-30/UC-26 rounding
 * and discount interaction remain unresolved under GAP-011 and are gated to D2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_packages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 64);
            $table->string('name_ar');
            $table->string('name_en');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->foreignUuid('created_by')->constrained('staff_users')->restrictOnDelete();
            $table->timestamps();
            $table->unique('code', 'subscription_packages_code_uq');
            $table->index(['is_active', 'display_order'], 'subscription_packages_active_idx');
        });

        /**
         * A package edit publishes a new version; it never rewrites the
         * conditions an active subscription already snapshotted (FR-ADM-05 AC-2).
         */
        Schema::create('subscription_package_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('package_id')->constrained('subscription_packages')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('name_ar');
            $table->string('name_en');
            $table->text('description_ar')->nullable();
            $table->text('description_en')->nullable();
            $table->decimal('price_amount', 20, 4);
            $table->char('price_currency', 3);
            $table->unsignedInteger('duration_days');
            $table->unsignedInteger('listing_limit');
            $table->unsignedInteger('featured_credit')->default(0);
            $table->unsignedInteger('social_publication_quota')->default(0);
            $table->boolean('includes_verified_badge')->default(false);
            $table->boolean('includes_search_priority')->default(false);
            $table->boolean('trial_available')->default(false);
            $table->string('status', 20)->default('draft');
            $table->dateTime('published_at')->nullable();
            $table->foreignUuid('created_by')->constrained('staff_users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['package_id', 'version_number'], 'package_versions_number_uq');
            $table->index(['package_id', 'status'], 'package_versions_status_idx');
        });

        /**
         * Trial entitlement is keyed by the canonical commercial-registration
         * hash so a new account for the same registration cannot claim it again
         * (FR-OFC-02 AC-1). The row outlives organization ownership changes.
         */
        Schema::create('subscription_trial_eligibilities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('commercial_registration_hash', 64);
            /**
             * The claiming organization is recorded for traceability, but the
             * entitlement belongs to the registration. If that organization is
             * ever removed the reference is nulled and the row remains, so the
             * trial cannot be reclaimed by re-registering (FR-OFC-02 AC-1).
             */
            $table->foreignUuid('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->uuid('claimed_subscription_id')->nullable();
            $table->dateTime('claimed_at');
            $table->timestamps();
            $table->unique('commercial_registration_hash', 'trial_eligibility_registration_uq');
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('package_version_id')->constrained('subscription_package_versions')->restrictOnDelete();
            $table->string('origin', 20);
            $table->string('status', 20);
            // Frozen entitlement snapshot: the conditions this subscription runs
            // under, independent of any later package version edit.
            $table->json('package_snapshot');
            $table->unsignedInteger('listing_limit');
            $table->unsignedInteger('featured_credit');
            $table->unsignedInteger('social_publication_quota');
            $table->boolean('includes_verified_badge');
            $table->boolean('includes_search_priority');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('activated_at')->nullable();
            $table->dateTime('expired_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->text('activation_reason')->nullable();
            $table->foreignUuid('activated_by')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'status'], 'subscriptions_org_status_idx');
            $table->index(['status', 'ends_at'], 'subscriptions_expiry_idx');
        });

        Schema::create('subscription_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->string('event', 50);
            $table->json('metadata')->nullable();
            $table->string('actor_type', 20)->nullable();
            $table->uuid('actor_id')->nullable();
            $table->dateTime('occurred_at');
            $table->timestamps();
            $table->index(['subscription_id', 'occurred_at'], 'subscription_events_timeline_idx');
        });

        /**
         * Consumed entitlement units (featured credit, social quota). A unique
         * idempotency key makes a retried consumption a no-op rather than a
         * second deduction.
         */
        Schema::create('subscription_feature_usages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->string('feature', 40);
            $table->unsignedInteger('quantity');
            $table->uuid('target_id')->nullable();
            $table->string('idempotency_key', 120);
            $table->dateTime('consumed_at');
            $table->timestamps();
            $table->unique(['subscription_id', 'feature', 'idempotency_key'], 'feature_usages_idempotency_uq');
            $table->index(['subscription_id', 'feature'], 'feature_usages_feature_idx');
        });

        /**
         * FR-ADM-06: percentage or fixed amount, a validity window and a bounded
         * use count, visible only to the targeted office.
         */
        Schema::create('subscription_special_discounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->foreignUuid('package_version_id')->constrained('subscription_package_versions')->restrictOnDelete();
            $table->string('discount_type', 20);
            $table->decimal('percentage', 5, 2)->nullable();
            $table->decimal('amount', 20, 4)->nullable();
            $table->char('amount_currency', 3)->nullable();
            $table->unsignedInteger('max_uses')->default(1);
            $table->unsignedInteger('used_count')->default(0);
            $table->dateTime('valid_from');
            $table->dateTime('valid_until');
            $table->dateTime('revoked_at')->nullable();
            $table->text('note')->nullable();
            $table->foreignUuid('created_by')->constrained('staff_users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'valid_until'], 'special_discounts_org_idx');
        });

        /**
         * FR-OFC-04: the seven-day and one-day reminders plus the expiry notice,
         * deduplicated per subscription and notice kind.
         */
        Schema::create('subscription_expiry_notices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->string('notice_kind', 20);
            $table->dateTime('dispatched_at');
            $table->timestamps();
            $table->unique(['subscription_id', 'notice_kind'], 'expiry_notices_kind_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_expiry_notices');
        Schema::dropIfExists('subscription_special_discounts');
        Schema::dropIfExists('subscription_feature_usages');
        Schema::dropIfExists('subscription_events');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_trial_eligibilities');
        Schema::dropIfExists('subscription_package_versions');
        Schema::dropIfExists('subscription_packages');
    }
};
