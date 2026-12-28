<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The approved Welcome screen (Figma 1:947) reads «بيتك القادم، من زاوية
 * مختلفة», with the comma. Puts it back where an earlier migration removed
 * it; a headline staff have since edited is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('content_app_screens')) {
            return;
        }

        DB::table('content_app_screens')
            ->where('key', 'welcome')
            ->where('headline_ar', 'بيتك القادم من زاوية مختلفة')
            ->update(['headline_ar' => 'بيتك القادم، من زاوية مختلفة', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // The comma is the approved text; nothing to undo.
    }
};
