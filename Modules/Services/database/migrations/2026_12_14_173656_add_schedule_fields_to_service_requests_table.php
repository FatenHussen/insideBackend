<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-SRV-02: the requester sees when support first called them and the
 * appointment agreed when the request is scheduled. `contacted_at` is set by
 * the move to contacted; `scheduled_at` is the appointment the staff member
 * enters with the move to scheduled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_requests', function (Blueprint $table): void {
            $table->dateTime('contacted_at')->nullable()->after('assigned_at');
            $table->dateTime('scheduled_at')->nullable()->after('contacted_at');
        });
    }

    public function down(): void
    {
        Schema::table('service_requests', function (Blueprint $table): void {
            $table->dropColumn(['contacted_at', 'scheduled_at']);
        });
    }
};
