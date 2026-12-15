<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile onboarding collects an office's name, area, address and optional
 * logo first; the commercial registration is supplied before verification.
 * Adds the office area, a WhatsApp number and a cover image for the public
 * office page, and lets the registration number wait until verification.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->foreignUuid('region_id')->nullable()->after('commercial_registration_hash')
                ->constrained('catalog_regions')->nullOnDelete();
            $table->string('whatsapp_number', 32)->nullable()->after('contact_numbers');
            $table->string('cover_path')->nullable()->after('logo_path');
            $table->text('commercial_registration_number')->nullable()->change();
            $table->char('commercial_registration_hash', 64)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('region_id');
            $table->dropColumn(['whatsapp_number', 'cover_path']);
        });
    }
};
