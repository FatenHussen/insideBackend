<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-ADM-11 (UC-47) numbered brokerage terms versions, and the immutable record
 * of who accepted which version and when (UC-17). A published version is never
 * edited and a version carrying consent is never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brokerage_terms_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedInteger('version_number');
            $table->string('title_ar');
            $table->string('title_en');
            $table->longText('body_ar');
            $table->longText('body_en');
            $table->string('status', 20)->default('draft');
            $table->string('body_hash', 64);
            $table->dateTime('published_at')->nullable();
            $table->dateTime('retired_at')->nullable();
            $table->foreignUuid('created_by')->constrained('staff_users')->restrictOnDelete();
            $table->foreignUuid('published_by')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestamps();
            $table->unique('version_number', 'brokerage_terms_version_number_uq');
            $table->index(['status', 'published_at'], 'brokerage_terms_status_idx');
        });

        Schema::create('brokerage_consents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('terms_version_id')->constrained('brokerage_terms_versions')->restrictOnDelete();
            $table->foreignUuid('user_id')->constrained('identity_users')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('accepted_body_hash', 64);
            $table->dateTime('accepted_at');
            $table->string('accepted_ip', 45)->nullable();
            $table->string('accepted_user_agent')->nullable();
            $table->timestamps();
            $table->unique(['terms_version_id', 'user_id'], 'brokerage_consents_version_user_uq');
            $table->index(['user_id', 'accepted_at'], 'brokerage_consents_user_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brokerage_consents');
        Schema::dropIfExists('brokerage_terms_versions');
    }
};
