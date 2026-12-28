<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «حذف» on a rejected or closed request (approved screen 1:10385) hides it
 * from its seeker only. The row, its timeline and its offers stay for the
 * team and the audit trail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_requests', function (Blueprint $table): void {
            $table->dateTime('seeker_hidden_at')->nullable()->after('responses_acknowledged_at');
        });
    }

    public function down(): void
    {
        Schema::table('property_requests', function (Blueprint $table): void {
            $table->dropColumn('seeker_hidden_at');
        });
    }
};
