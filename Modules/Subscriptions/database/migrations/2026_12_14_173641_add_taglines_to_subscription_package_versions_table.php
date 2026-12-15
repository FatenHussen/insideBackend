<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-ADM-05: a short marketing line shown under the package name on the
 * package selection screen ("for small offices"). Presentation only; it is
 * not part of the entitlement snapshot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_package_versions', function (Blueprint $table): void {
            $table->string('tagline_ar', 120)->nullable();
            $table->string('tagline_en', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_package_versions', function (Blueprint $table): void {
            $table->dropColumn(['tagline_ar', 'tagline_en']);
        });
    }
};
