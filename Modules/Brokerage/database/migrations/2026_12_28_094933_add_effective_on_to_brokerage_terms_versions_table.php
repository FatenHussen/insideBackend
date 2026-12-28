<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UC-47 step 2: the administrator writes a version's effective date with its
 * text. A draft may leave it empty; publishing fills it with the publication
 * day. Versions published before this column existed take their publication
 * day, which is when they actually came into force.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('brokerage_terms_versions', function (Blueprint $table): void {
            $table->date('effective_on')->nullable()->after('body_hash');
        });

        DB::table('brokerage_terms_versions')->whereNotNull('published_at')->orderBy('id')
            ->each(function (object $version): void {
                DB::table('brokerage_terms_versions')->where('id', $version->id)
                    ->update(['effective_on' => substr((string) $version->published_at, 0, 10)]);
            });
    }

    public function down(): void
    {
        Schema::table('brokerage_terms_versions', function (Blueprint $table): void {
            $table->dropColumn('effective_on');
        });
    }
};
