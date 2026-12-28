<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Keep the public Welcome headline identical to the approved screen. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('content_app_screens')) {
            return;
        }

        DB::table('content_app_screens')
            ->where('key', 'welcome')
            ->where('headline_ar', 'بيتك القادم، من زاوية مختلفة')
            ->update(['headline_ar' => 'بيتك القادم من زاوية مختلفة', 'updated_at' => now()]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('content_app_screens')) {
            return;
        }

        DB::table('content_app_screens')
            ->where('key', 'welcome')
            ->where('headline_ar', 'بيتك القادم من زاوية مختلفة')
            ->update(['headline_ar' => 'بيتك القادم، من زاوية مختلفة', 'updated_at' => now()]);
    }
};
