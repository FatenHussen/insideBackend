<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The listing page groups dynamic attributes into specifications, features
 * and facilities, each with an icon. Both are presentation metadata only and
 * never change validation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_attribute_definitions', function (Blueprint $table): void {
            $table->string('display_group', 20)->default('specification')->after('value_type');
            $table->string('icon_key', 60)->nullable()->after('display_group');
        });
    }

    public function down(): void
    {
        Schema::table('catalog_attribute_definitions', function (Blueprint $table): void {
            $table->dropColumn(['display_group', 'icon_key']);
        });
    }
};
