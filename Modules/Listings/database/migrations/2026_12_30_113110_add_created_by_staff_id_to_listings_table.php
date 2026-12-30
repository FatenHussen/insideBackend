<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A listing the team entered from the dashboard on behalf of an owner or an
 * office. Only such listings accept the staff wizard; a customer's own
 * listing is never edited from the dashboard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->foreignUuid('created_by_staff_id')->nullable()->after('publisher_type')->constrained('staff_users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by_staff_id');
        });
    }
};
