<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The support channels behind «المساعدة والدعم» (Figma 1:7327), edited from
 * the dashboard. One row; an empty field falls back to the deployment
 * configuration (INSIDE_CONTACT_*, INSIDE_SUPPORT_HOURS_*).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_contact_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('phone', 40)->nullable();
            $table->string('whatsapp', 40)->nullable();
            $table->string('email', 160)->nullable();
            $table->string('hours_ar', 120)->nullable();
            $table->string('hours_en', 120)->nullable();
            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_contact_settings');
    }
};
