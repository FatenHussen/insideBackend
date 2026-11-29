<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_user_id')->constrained('identity_users')->restrictOnDelete();
            $table->string('slug', 160)->unique();
            $table->string('commercial_name', 200);
            $table->text('commercial_registration_number');
            $table->char('commercial_registration_hash', 64)->unique();
            $table->string('logo_path')->nullable();
            $table->text('address');
            $table->json('contact_numbers');
            $table->text('description')->nullable();
            $table->string('verification_status', 40)->default('draft')->index();
            $table->string('account_status', 40)->default('active')->index();
            $table->unsignedInteger('profile_version')->default(1);
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();
            $table->unique('owner_user_id');
        });

        Schema::create('organization_capabilities', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('status', 40)->default('inactive');
            $table->timestamps();
            $table->unique(['organization_id', 'type'], 'org_capabilities_pair_uq');
        });

        Schema::create('organization_document_requirements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('organization_type', 40);
            $table->string('code', 80);
            $table->string('name_ar', 160);
            $table->string('name_en', 160);
            $table->boolean('is_required')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['organization_type', 'code'], 'org_document_requirements_type_code_uq');
        });

        Schema::create('organization_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignUuid('requirement_id')->nullable()->constrained('organization_document_requirements')->restrictOnDelete();
            $table->string('document_type', 80);
            $table->string('disk', 40)->default('local');
            $table->string('path');
            $table->string('original_name', 255);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);
            $table->unsignedInteger('version')->default(1);
            $table->foreignUuid('replaces_document_id')->nullable()->constrained('organization_documents')->nullOnDelete();
            $table->dateTime('replaced_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'document_type', 'replaced_at'], 'org_documents_current_idx');
        });

        Schema::create('organization_verification_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('organization_id')->constrained('organizations')->restrictOnDelete();
            $table->unsignedInteger('submission_version');
            $table->unsignedInteger('profile_version');
            $table->json('document_versions');
            $table->string('status', 40)->default('pending')->index();
            $table->foreignUuid('locked_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->dateTime('locked_at')->nullable();
            $table->dateTime('submitted_at');
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'submission_version'], 'org_verification_submission_uq');
        });

        Schema::create('organization_verification_decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('verification_request_id');
            $table->foreignUuid('reviewer_id')->constrained('staff_users')->restrictOnDelete();
            $table->string('decision', 40);
            $table->text('reason')->nullable();
            $table->unsignedInteger('submission_version');
            $table->timestamps();
            $table->foreign('verification_request_id', 'org_decisions_request_fk')->references('id')->on('organization_verification_requests')->restrictOnDelete();
            $table->unique('verification_request_id', 'org_decisions_request_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('organization_verification_decisions');
        Schema::dropIfExists('organization_verification_requests');
        Schema::dropIfExists('organization_documents');
        Schema::dropIfExists('organization_document_requirements');
        Schema::dropIfExists('organization_capabilities');
        Schema::dropIfExists('organizations');
    }
};
