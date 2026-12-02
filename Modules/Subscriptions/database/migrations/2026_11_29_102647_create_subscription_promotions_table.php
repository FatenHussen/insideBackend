<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-ADM-07 AC-2 / UC-43 A1: manual promotion of a target in a placement for
 * a period, with its reason. The target is polymorphic so listing promotion
 * joins the same table when Listings exists; only offices are accepted today.
 * Rows are never deleted: a cancellation is recorded with actor and reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_promotions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('target_type', 40);
            $table->uuid('target_id');
            $table->string('placement', 40);
            $table->string('source', 20)->default('manual');
            $table->text('reason');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->foreignUuid('created_by')->constrained('staff_users')->restrictOnDelete();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
            $table->index(['target_type', 'target_id'], 'subscription_promotions_target_idx');
            $table->index(['placement', 'starts_at', 'ends_at'], 'subscription_promotions_window_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_promotions');
    }
};
