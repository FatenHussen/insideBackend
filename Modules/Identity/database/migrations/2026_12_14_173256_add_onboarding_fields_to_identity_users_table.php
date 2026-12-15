<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile onboarding verifies the phone first and collects the name and home
 * area on the next screen, so a freshly verified account has no display name
 * yet. Adds the customer's optional home area from the region catalogue.
 * Rolling back keeps display_name nullable: accounts created without a name
 * would otherwise block the rollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identity_users', function (Blueprint $table): void {
            $table->string('display_name', 120)->nullable()->change();
            $table->foreignUuid('home_region_id')->nullable()->after('profile_image_path')
                ->constrained('catalog_regions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('identity_users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('home_region_id');
        });
    }
};
