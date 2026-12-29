<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «شروط الاستخدام» and «الخصوصية» (Figma 1:7444) and the /terms and
 * /privacy web pages: versioned texts written in the dashboard. A version is
 * edited as a draft and frozen once published; the newest published version
 * is the one shown.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_legal_pages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type', 20);
            $table->string('version', 40);
            $table->string('title_ar', 200);
            $table->string('title_en', 200)->nullable();
            $table->longText('body_ar');
            $table->longText('body_en')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->foreignUuid('created_by')->constrained('staff_users');
            $table->foreignUuid('updated_by')->nullable()->constrained('staff_users');
            $table->foreignUuid('published_by')->nullable()->constrained('staff_users');
            $table->timestamps();
            $table->unique(['type', 'version'], 'content_legal_pages_type_version_uq');
            $table->index(['type', 'published_at'], 'content_legal_pages_type_published_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_legal_pages');
    }
};
