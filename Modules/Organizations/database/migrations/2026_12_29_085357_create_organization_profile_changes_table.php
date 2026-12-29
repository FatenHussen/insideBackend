<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «تغيير الاسم بيمر بمراجعة فريق Inside» (Figma 1:16180): a verified office
 * edits its page at once, but a new name or registration number waits here
 * for a reviewer. One open change per office; a newer request replaces it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_profile_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignUuid('requested_by')->constrained('identity_users')->restrictOnDelete();
            $table->json('changes');
            $table->string('status', 20)->default('pending');
            $table->foreignUuid('decided_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_reason', 2000)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at'], 'organization_profile_changes_status_idx');
            $table->index(['organization_id', 'status'], 'organization_profile_changes_org_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_profile_changes');
    }
};
