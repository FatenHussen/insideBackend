<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two report rules from the approved screens:
 *
 * - A user may report the same listing for the same reason again once the
 *   earlier report is closed. `open_key` holds reporter, listing and reason
 *   only while the report is open and is cleared on resolution; its unique
 *   index allows one open report per triple, and NULLs never collide.
 * - The confirmation screen shows a short sequential number («RPT-0217»).
 *   Reports already filed are numbered in the order they were filed.
 *
 * On MySQL the listing_id foreign key uses the old unique triple as its
 * index, so an index starting with listing_id is created before the triple
 * is dropped (error 1553 otherwise).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->index(['listing_id', 'reporter_user_id', 'reason', 'status'], 'moderation_listing_reports_open_idx');
        });

        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->char('open_key', 64)->nullable()->after('reason');
            $table->unsignedInteger('reference_number')->nullable()->after('reference');
        });

        $number = 0;
        foreach (DB::table('moderation_listing_reports')->orderBy('created_at')->orderBy('id')
            ->get(['id', 'listing_id', 'reporter_user_id', 'reason', 'status']) as $report) {
            $number++;
            DB::table('moderation_listing_reports')->where('id', $report->id)->update([
                'reference_number' => $number,
                'reference' => 'RPT-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
                'open_key' => $report->status === 'open'
                    ? hash('sha256', $report->listing_id.'|'.$report->reporter_user_id.'|'.$report->reason)
                    : null,
            ]);
        }

        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->unique('open_key', 'moderation_listing_reports_open_key_uq');
            $table->unique('reference_number', 'moderation_listing_reports_number_uq');
        });

        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->dropUnique('moderation_listing_reports_uq');
        });
    }

    /** Fails if a closed report was filed again meanwhile; those rows must be merged by hand first. */
    public function down(): void
    {
        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->unique(['listing_id', 'reporter_user_id', 'reason'], 'moderation_listing_reports_uq');
        });

        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->dropUnique('moderation_listing_reports_open_key_uq');
            $table->dropUnique('moderation_listing_reports_number_uq');
        });

        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->dropColumn(['open_key', 'reference_number']);
        });

        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->dropIndex('moderation_listing_reports_open_idx');
        });
    }
};
