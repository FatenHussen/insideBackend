<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `hidden_reason` holds every reason a listing is hidden for, sorted and
 * comma-joined. With over_limit, account and office_suspended added to
 * availability, moderation and subscription, several reasons at once no longer
 * fit in 40 characters, and MySQL strict mode would refuse the save.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->string('hidden_reason', 120)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->string('hidden_reason', 40)->nullable()->change();
        });
    }
};
