<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The approved screens show a short sequential number for each project
 * («PRJ-0031»), opportunity («OPP-0014») and registration of interest
 * («INT-0387»), in the style of the report numbers («RPT-0217»). Rows that
 * already exist are numbered in the order they were created.
 */
return new class extends Migration
{
    /** @var array<string, string> table => prefix */
    private const TABLES = [
        'investment_projects' => 'PRJ-',
        'investment_opportunities' => 'OPP-',
        'investment_interests' => 'INT-',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName => $prefix) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->string('reference', 20)->nullable()->after('id');
                $table->unsignedInteger('reference_number')->nullable()->after('reference');
            });

            $number = 0;
            foreach (DB::table($tableName)->orderBy('created_at')->orderBy('id')->pluck('id') as $id) {
                $number++;
                DB::table($tableName)->where('id', $id)->update([
                    'reference_number' => $number,
                    'reference' => $prefix.str_pad((string) $number, 4, '0', STR_PAD_LEFT),
                ]);
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->unique('reference', $tableName.'_reference_uq');
                $table->unique('reference_number', $tableName.'_reference_number_uq');
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $table->dropUnique($tableName.'_reference_uq');
                $table->dropUnique($tableName.'_reference_number_uq');
            });
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn(['reference', 'reference_number']);
            });
        }
    }
};
