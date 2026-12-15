<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-INV-04 opportunity screen: whether the expected return is yearly or over
 * the whole term, whether it is an estimate ("14% سنوياً (تقديري)"), and
 * whether the investment start is promised to the day or only the month
 * ("نيسان 2027"). Existing rows read as an estimate with a day-precise start.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('investment_opportunities', function (Blueprint $table): void {
            /** day | month */
            $table->string('investment_starts_precision', 10)->default('day')->after('investment_starts_on');
            /** annual | total */
            $table->string('return_period', 10)->nullable()->after('expected_return_note');
            $table->boolean('return_is_estimated')->default(true)->after('return_period');
        });
    }

    public function down(): void
    {
        Schema::table('investment_opportunities', function (Blueprint $table): void {
            $table->dropColumn(['investment_starts_precision', 'return_period', 'return_is_estimated']);
        });
    }
};
