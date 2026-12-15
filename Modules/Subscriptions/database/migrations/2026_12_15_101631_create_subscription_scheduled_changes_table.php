<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D2 (BR-30/UC-26): a package downgrade the office asked to take effect at its
 * next renewal. The intent is recorded now; the renewal step, which belongs to
 * the online payment flow, applies it. At most one pending change exists per
 * subscription, enforced under a lock on the subscription row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_scheduled_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->foreignUuid('target_package_version_id')->constrained('subscription_package_versions')->restrictOnDelete();
            $table->string('status', 20);
            $table->dateTime('effective_at');
            $table->foreignUuid('requested_by')->constrained('identity_users')->restrictOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->dateTime('applied_at')->nullable();
            $table->timestamps();
            $table->index(['subscription_id', 'status'], 'subscription_changes_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_scheduled_changes');
    }
};
