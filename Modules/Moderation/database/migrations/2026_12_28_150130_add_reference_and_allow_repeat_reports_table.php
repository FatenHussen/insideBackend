<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each report gets a readable RPT number. The same user may report the same
 * listing and reason again after the previous report is closed, so the old
 * unique triple is replaced by a lookup index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->string('reference', 20)->nullable()->after('id');
        });

        $used = [];
        foreach (DB::table('moderation_listing_reports')->orderBy('created_at')->orderBy('id')->pluck('id') as $id) {
            do {
                $reference = 'RPT-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
            } while (isset($used[$reference]));
            $used[$reference] = true;
            DB::table('moderation_listing_reports')->where('id', $id)->update(['reference' => $reference]);
        }

        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->unique('reference', 'moderation_listing_reports_reference_uq');
            $table->dropUnique('moderation_listing_reports_uq');
            $table->index(['listing_id', 'reporter_user_id', 'reason', 'status'], 'moderation_listing_reports_open_idx');
        });
    }

    public function down(): void
    {
        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->dropIndex('moderation_listing_reports_open_idx');
            $table->dropUnique('moderation_listing_reports_reference_uq');
            $table->dropColumn('reference');
            $table->unique(['listing_id', 'reporter_user_id', 'reason'], 'moderation_listing_reports_uq');
        });
    }
};
