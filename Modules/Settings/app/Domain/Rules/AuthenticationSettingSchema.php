<?php

namespace Modules\Settings\Domain\Rules;

final class AuthenticationSettingSchema
{
    public const DEFAULTS = [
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

    public const BOUNDS = [
        'otp_expiration_seconds' => [60, 600],
        'otp_resend_cooldown_seconds' => [60, 900],
        'otp_attempt_limit' => [1, 10],
        'otp_hourly_limit' => [1, 10],
        'otp_daily_limit' => [1, 30],
        'otp_lockout_seconds' => [900, 86400],
        'otp_ip_hourly_limit' => [1, 1000],
        'otp_device_hourly_limit' => [1, 100],
        'staff_login_attempt_limit' => [1, 10],
        'staff_login_lockout_seconds' => [900, 86400],
        'staff_session_inactivity_seconds' => [300, 3600],
    ];

    /** @return array<string, array<int, string>> */
    public static function rules(): array
    {
        $rules = [
            'otp_length' => ['sometimes', 'required', 'integer', 'in:6'],
            'supported_languages' => ['sometimes', 'required', 'array', 'size:2'],
            'supported_languages.*' => ['required', 'string', 'distinct', 'in:ar,en'],
        ];

        foreach (self::BOUNDS as $name => [$minimum, $maximum]) {
            $rules[$name] = ['sometimes', 'required', 'integer', "between:{$minimum},{$maximum}"];
        }

        return $rules;
    }
}
