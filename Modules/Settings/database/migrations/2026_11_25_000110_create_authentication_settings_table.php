<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = [
            'otp_length' => 6,
            'otp_expiration_seconds' => 300,
            'otp_resend_cooldown_seconds' => 60,
            'otp_attempt_limit' => 5,
            'otp_hourly_limit' => 3,
            'otp_daily_limit' => 10,
            'otp_lockout_seconds' => 900,
            'otp_ip_hourly_limit' => 30,
            'otp_device_hourly_limit' => 10,
            'staff_login_attempt_limit' => 5,
            'staff_login_lockout_seconds' => 900,
            'staff_session_inactivity_seconds' => 1800,
            'supported_languages' => ['ar', 'en'],
        ];

        Schema::create('authentication_settings', function (Blueprint $table) use ($defaults): void {
            $table->uuid('id')->primary();

            foreach ($defaults as $name => $default) {
                if (is_int($default)) {
                    $table->unsignedInteger($name)->default($default);
                } else {
                    $table->json($name);
                }
            }

            $table->uuid('updated_by')->nullable();
            $table->timestamps();
        });

        $values = $defaults;
        $values['supported_languages'] = json_encode($values['supported_languages'], JSON_THROW_ON_ERROR);

        DB::table('authentication_settings')->insert([
            'id' => '00000000-0000-4000-8000-000000000001',
            ...$values,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('authentication_settings');
    }
};
