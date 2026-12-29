<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The approved package screens (Figma 1:13317, 1:13957): «بالتجربة المجانية
 * ما في شارة». The badge comes with a bought or granted package, never with
 * the free trial, so trials already claimed lose it too.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('subscriptions')->where('origin', 'trial')->where('includes_verified_badge', true)
            ->update(['includes_verified_badge' => false, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // The rule stands; nothing to restore.
    }
};
