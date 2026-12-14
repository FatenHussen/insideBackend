<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-ADM-15 AC-1: banners with an image, a link, a placement and a display
 * period. The legacy banner behaviour is unavailable (GAP-013), so this is a
 * clean D1 model whose parity with the existing application is unverified.
 *
 * A link is either absent, an allow-listed in-app screen with an optional
 * target id, or an https URL; the three link columns are mutually exclusive
 * by `link_type`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_banners', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('title_ar', 200);
            $table->string('title_en', 200)->nullable();
            $table->string('image_path', 500);
            $table->string('placement', 40);
            $table->string('link_type', 20)->default('none');
            $table->string('link_screen', 60)->nullable();
            $table->uuid('link_target_id')->nullable();
            $table->string('link_url', 2048)->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->foreignUuid('created_by')->constrained('staff_users')->restrictOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['placement', 'is_active', 'starts_at', 'ends_at'], 'content_banners_live_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_banners');
    }
};
