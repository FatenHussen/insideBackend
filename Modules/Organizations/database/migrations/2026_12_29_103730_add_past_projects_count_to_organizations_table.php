<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «6 منفّذ سابقاً» on the developer page (Figma 1:17748): projects delivered
 * before joining INSIDE, as the developer states them. Null until set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->unsignedSmallInteger('past_projects_count')->nullable()->after('working_hours');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table): void {
            $table->dropColumn('past_projects_count');
        });
    }
};
