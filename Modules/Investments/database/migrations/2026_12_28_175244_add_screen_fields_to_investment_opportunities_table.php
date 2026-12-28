<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Opportunity screens: the sector chip («تجاري», «زراعي»), the upper end of
 * the expected return range («12–16%»), the company's manual close («إغلاق
 * الفرصة») with its optional reason, and deletion of a rejected or draft
 * opportunity (soft, so references and review history stay intact).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investment_opportunities', function (Blueprint $table): void {
            /** residential | commercial | agricultural | tourism */
            $table->string('sector', 20)->nullable()->after('kind');
            $table->decimal('expected_return_max_percentage', 7, 2)->nullable()->after('expected_return_percentage');
            $table->dateTime('closed_at')->nullable()->after('published_at');
            $table->string('close_reason', 500)->nullable()->after('closed_at');
            $table->softDeletes();
            $table->index(['status', 'sector'], 'inv_opportunities_status_sector_idx');
        });
    }

    public function down(): void
    {
        Schema::table('investment_opportunities', function (Blueprint $table): void {
            $table->dropIndex('inv_opportunities_status_sector_idx');
            $table->dropSoftDeletes();
            $table->dropColumn(['sector', 'expected_return_max_percentage', 'closed_at', 'close_reason']);
        });
    }
};
