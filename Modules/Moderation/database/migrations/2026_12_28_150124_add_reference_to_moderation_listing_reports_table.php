<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** The report confirmation screen shows a public number such as RPT-0217. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->string('reference', 20)->nullable()->unique()->after('id');
        });

        foreach (DB::table('moderation_listing_reports')->whereNull('reference')->orderBy('created_at')->pluck('id') as $id) {
            DB::table('moderation_listing_reports')->where('id', $id)->update([
                'reference' => 'RPT-'.strtoupper(Str::random(8)),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->dropUnique(['reference']);
            $table->dropColumn('reference');
        });
    }
};
