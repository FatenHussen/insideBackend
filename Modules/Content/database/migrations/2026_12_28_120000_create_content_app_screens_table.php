<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Splash and welcome copy and background images, edited from the dashboard
 * and read by the app before sign-in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_app_screens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('key', 20)->unique();
            $table->string('image_path', 500)->nullable();
            $table->string('tagline_ar', 200)->nullable();
            $table->string('tagline_en', 200)->nullable();
            $table->string('location_ar', 120)->nullable();
            $table->string('location_en', 120)->nullable();
            $table->string('headline_ar', 200)->nullable();
            $table->string('headline_en', 200)->nullable();
            $table->string('body_ar', 300)->nullable();
            $table->string('body_en', 300)->nullable();
            $table->string('primary_cta_ar', 60)->nullable();
            $table->string('primary_cta_en', 60)->nullable();
            $table->string('secondary_cta_ar', 60)->nullable();
            $table->string('secondary_cta_en', 60)->nullable();
            $table->string('tertiary_cta_ar', 60)->nullable();
            $table->string('tertiary_cta_en', 60)->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('staff_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_app_screens');
    }
};
