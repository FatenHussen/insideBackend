<?php

namespace Modules\Identity\Domain\Contracts;

interface AuthenticationSettings
{
    /**
     * @return array{
     *   otp_length: int, otp_expiration_seconds: int, otp_resend_cooldown_seconds: int,
     *   otp_attempt_limit: int, otp_hourly_limit: int, otp_daily_limit: int,
     *   otp_lockout_seconds: int, otp_ip_hourly_limit: int, otp_device_hourly_limit: int,
     *   staff_login_attempt_limit: int, staff_login_lockout_seconds: int,
     *   staff_session_inactivity_seconds: int, supported_languages: array<int, string>
     * }
     */
    public function all(): array;
}
