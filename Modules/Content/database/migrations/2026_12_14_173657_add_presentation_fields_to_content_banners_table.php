<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-ADM-15 AC-1: the home banner shows a subtitle under its title and a call
 * to action button. Both are optional and bilingual like the title.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_banners', function (Blueprint $table): void {
            $table->string('subtitle_ar', 300)->nullable()->after('title_en');
            $table->string('subtitle_en', 300)->nullable()->after('subtitle_ar');
            $table->string('cta_label_ar', 60)->nullable()->after('subtitle_en');
            $table->string('cta_label_en', 60)->nullable()->after('cta_label_ar');
        });
    }

    public function down(): void
    {
        Schema::table('content_banners', function (Blueprint $table): void {
            $table->dropColumn(['subtitle_ar', 'subtitle_en', 'cta_label_ar', 'cta_label_en']);
        });
    }
};
