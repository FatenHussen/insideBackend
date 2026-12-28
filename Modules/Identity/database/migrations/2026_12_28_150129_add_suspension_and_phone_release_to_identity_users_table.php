<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A suspended customer must see when the account was stopped and the message
 * staff wrote for them. After deletion the phone stays reserved for a cooling
 * period, then is rewritten so the same number can register again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('identity_users', function (Blueprint $table): void {
            $table->string('phone', 64)->change();
            $table->timestamp('suspended_at')->nullable()->after('status');
            $table->string('suspension_user_message', 500)->nullable()->after('suspended_at');
            $table->timestamp('phone_released_at')->nullable()->after('suspension_user_message');
        });
    }

    public function down(): void
    {
        Schema::table('identity_users', function (Blueprint $table): void {
            $table->dropColumn(['suspended_at', 'suspension_user_message', 'phone_released_at']);
            $table->string('phone', 20)->change();
        });
    }
};
