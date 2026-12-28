<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRS R05 «تحديث نسبة الاكتمال بعد المراجعة»: a company's new completion
 * percentage for a published opportunity waits for review, as a project's
 * progress update does; the public value moves only on approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_opportunity_completion_updates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('opportunity_id')->constrained('investment_opportunities')->cascadeOnDelete();
            $table->unsignedTinyInteger('completion_percentage');
            $table->unsignedTinyInteger('previous_percentage');
            $table->text('note')->nullable();
            $table->string('status', 40)->default('pending_review');
            /** Set only while pending: one pending update per opportunity. */
            $table->uuid('pending_opportunity_id')->nullable()->unique('inv_completion_updates_pending_uq');
            $table->foreignUuid('submitted_by_user_id')->nullable()->constrained('identity_users')->nullOnDelete();
            $table->dateTime('submitted_at');
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamps();
            $table->index(['opportunity_id', 'status', 'submitted_at'], 'inv_completion_updates_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_opportunity_completion_updates');
    }
};
