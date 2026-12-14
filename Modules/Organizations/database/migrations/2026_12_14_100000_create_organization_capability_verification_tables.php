<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-INV-01 / UC-30 (D3): developer and investment-company capabilities are
 * verified separately from the office. Their evidence and submissions live in
 * their own tables so a capability request can never change the office's
 * verification status, its `real_estate_office` capability, or the document
 * snapshot an office verification is decided on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_capability_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('capability_type', 40);
            $table->foreignUuid('requirement_id')->constrained('organization_document_requirements')->restrictOnDelete();
            $table->string('document_type', 80);
            $table->string('disk', 40)->default('local');
            $table->string('path');
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedInteger('version')->default(1);
            $table->foreignUuid('replaces_document_id')->nullable()->constrained('organization_capability_documents')->nullOnDelete();
            $table->dateTime('replaced_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'capability_type', 'document_type', 'replaced_at'], 'org_cap_documents_current_idx');
        });

        Schema::create('organization_capability_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->string('capability_type', 40);
            $table->unsignedInteger('submission_version');
            $table->json('document_versions');
            $table->string('status', 40)->default('pending')->index();
            $table->dateTime('submitted_at');
            $table->foreignUuid('decided_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'capability_type', 'submission_version'], 'org_cap_requests_submission_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_capability_requests');
        Schema::dropIfExists('organization_capability_documents');
    }
};
